<?php
//Realizo Arturo Rangel
namespace App\Http\Controllers\Admin\InformeQuincenal;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Carbon\Carbon;
use App\Models\Acuse;
use App\Models\Institucion;
use App\Models\Periodo;

class PeriodoInformadoController extends Controller
{
    /**
     * INICIALIZACIÓN de la vista.
     * Se ejecuta la primera vez y cada vez que se usa "Restablecer criterios de búsqueda".
     * Por default se carga el periodo vigente (estatus=1 y fecha actual dentro de
     * fecha_reporte_inicial y fecha_reporte_final).
     */
    public function index()
    {
        $hoy = Carbon::today();

        // Varios periodos pueden tener estatus=true, por eso el vigente se determina por la fecha actual.
        // Si las ventanas de reporte se traslapan, se toma el que inició más recientemente.
        $periodosDisponibles = Periodo::where('estatus', true)
            ->whereDate('fecha_inicial', '<=', $hoy)
            ->orderBy('fecha_inicial', 'desc')
            ->get();

        $periodoActivo = $periodosDisponibles->first(function ($candidato) use ($hoy, $periodosDisponibles) {
            $anterior = $periodosDisponibles->first(
                fn ($periodo) => Carbon::parse($periodo->fecha_inicial)->lt(Carbon::parse($candidato->fecha_inicial))
            );

            return !$anterior || Carbon::parse($anterior->fecha_reporte_final)->startOfDay()->lt($hoy);
        });

        $ejercicioSeleccionado = $periodoActivo
            ? $periodoActivo->ejercicio
            : Carbon::now()->year;

        return $this->armarVista($periodoActivo, $ejercicioSeleccionado);
    }

    /**
     * BÚSQUEDA (POST). Recibe los criterios de búsqueda, los valida y
     * regresa la vista con las estadísticas y el listado del periodo solicitado.
     */
    public function buscarPeriodoInformado(Request $request)
    {
        //Inicio - validación de los datos del request (formulario de búsqueda)
        $validator = Validator::make($request->all(), [
            'ejercicio' => ['required', 'integer', Rule::exists('periodos', 'ejercicio')->where('estatus', true)],
            'periodo'   => ['required', 'integer', Rule::exists('periodos', 'id')
                                ->where('estatus', true)
                                ->where('ejercicio', $request->input('ejercicio'))],
        ], [
            'ejercicio.required' => 'El EJERCICIO es un dato obligatorio.',
            'ejercicio.integer'  => 'El EJERCICIO seleccionado no es válido.',
            'ejercicio.exists'   => 'El EJERCICIO seleccionado no existe.',
            'periodo.required'   => 'El PERIODO INFORMADO es un dato obligatorio.',
            'periodo.integer'    => 'El PERIODO INFORMADO seleccionado no es válido.',
            'periodo.exists'     => 'El PERIODO INFORMADO seleccionado no existe o no pertenece al ejercicio seleccionado.',
        ]);

        if ($validator->fails()) {
            return redirect()->route('periodo-informado')->withErrors($validator)->withInput();
        }
        //Fin - validación de los datos del request (formulario de búsqueda)

        $periodo = Periodo::where('estatus', true)->find($request->input('periodo'));

        return $this->armarVista($periodo, (int) $request->input('ejercicio'));
    }

    /**
     * Devuelve (JSON) los periodos con estatus=1 de un ejercicio.
     * Se usa al cambiar el select "ejercicio" para recargar el select de periodos.
     */
    public function periodosPorEjercicio($ejercicio)
    {
        $periodos = Periodo::where('estatus', true)
            ->where('ejercicio', (int) $ejercicio)
            ->whereDate('fecha_inicial', '<=', Carbon::today())
            ->orderBy('fecha_inicial', 'desc')
            ->get(['id', 'descripcion']);

        return response()->json($periodos);
    }

    /**
     * Arma la información (estadísticas y tabla) del periodo indicado y devuelve la vista.
     */
    private function armarVista($periodo, $ejercicioSeleccionado)
    {
        // Periodos (estatus=1) del ejercicio por default o del ejercicio seleccionado
        $periodos = Periodo::where('estatus', true)
            ->where('ejercicio', $ejercicioSeleccionado)
            ->whereDate('fecha_inicial', '<=', Carbon::today())
            ->orderBy('fecha_inicial', 'desc')
            ->get(['id', 'descripcion', 'ejercicio', 'fecha_inicial']);

        // Ejercicios disponibles (con al menos un periodo activo) para el select de ejercicio
        $ejercicios = Periodo::where('estatus', true)
            ->distinct()
            ->orderBy('ejercicio', 'desc')
            ->pluck('ejercicio');
        if ($ejercicios->isEmpty()) {
            $ejercicios = collect([Carbon::now()->year]);
        }

        $informe = $this->calcularInforme($periodo);

        return view('admin.informeQuincenal.periodo', [
            'periodos'              => $periodos,
            'ejercicios'            => $ejercicios,
            'ejercicioSeleccionado' => $ejercicioSeleccionado,
            'periodoSeleccionado'   => $periodo ? $periodo->id : null,
            'stats'                 => $informe['stats'],
            'entes'                 => $informe['entes'],
        ]);
    }

    /**
     * Lógica de cumplimiento por INSTITUCIÓN (no por cantidad de acuses):
     *  - ambito_competencia = 0 (OIC)    -> cumple si entregó 1 acuse en el periodo
     *  - ambito_competencia = 1 (SG+OIC) -> cumple si entregó 2 acuses en el periodo
     *  - Porcentaje = (instituciones que cumplieron * 100) / total instituciones estatus=1
     *  - "A tiempo": cumplió y todos sus acuses son estado_reporte_acuse=1
     *  - "Extemporáneo": cumplió y al menos un acuse es estado_reporte_acuse=2
     */
    private function calcularInforme($periodo)
    {
        $totalInstituciones = Institucion::where('estatus', true)->count();

        $aTiempo = 0;
        $extemporaneo = 0;
        $entes = collect();

        if ($periodo) {
            $institucionesActivas = Institucion::where('estatus', true)
                ->get(['id', 'ambito_competencia'])
                ->keyBy('id');

            $acuses = Acuse::with(['institucion' => fn($q) => $q->where('estatus', true)])
                ->where('periodo_id', $periodo->id)
                ->where('estatus', true) // excluye acuses anulados
                ->whereIn('institucion_id', $institucionesActivas->keys()) // solo instituciones activas
                ->get();

            // Acuses agrupados por institución (solo instituciones activas)
            $porInstitucion = $acuses
                ->filter(fn($a) => $institucionesActivas->has($a->institucion_id))
                ->groupBy('institucion_id');

            foreach ($porInstitucion as $institucionId => $acusesInst) {
                $ambito = (int) $institucionesActivas[$institucionId]->ambito_competencia;
                $requeridos = ($ambito === 1) ? 2 : 1;

                if ($acusesInst->count() >= $requeridos) {
                    $hayExtemporaneo = $acusesInst->contains(fn($a) => (int) $a->estado_reporte_acuse === 2);
                    $hayExtemporaneo ? $extemporaneo++ : $aTiempo++;
                }
            }

            // Información que llena la tabla (un renglón por acuse)
            $entes = $acuses->map(function ($acuse) {
                $fechaBase = $acuse->fecha_reporte_acuse;
                $esExtemporaneo = ((int) $acuse->estado_reporte_acuse === 2);

                return [
                    'acuse_id'  => $acuse->id,
                    'nombre'    => $acuse->institucion ? $acuse->institucion->nombre : 'Ente no registrado',
                    'registros' => $acuse->total_registros,
                    'fecha'     => $fechaBase ? Carbon::parse($fechaBase)->format('Y-m-d') : 'Sin fecha',
                    'estatus'   => $esExtemporaneo ? 'Extemporáneo' : 'Normal',
                    'color'     => $esExtemporaneo ? 'warning' : 'success',
                    'reporta'   => ((int) $acuse->tipo_acuse === 1) ? 'SG' : 'OIC',
                ];
            })->values();
        }

        // Instituciones que entregaron = a tiempo + extemporáneo; el resto no ha cumplido
        $cumplieron = $aTiempo + $extemporaneo;
        $noCumplieron = $totalInstituciones - $cumplieron;

        // Regla de 3
        $porcentajeCumplimiento = $totalInstituciones > 0
            ? round(($cumplieron * 100) / $totalInstituciones, 0)
            : 0;

        $stats = [
            [
                'color' => 'warning',
                'label' => 'Porcentaje de cumplimiento',
                'value' => $porcentajeCumplimiento . '%',
            ],
            [
                'color' => 'info',
                'label' => 'Entes públicos que reportaron a tiempo',
                'value' => $aTiempo,
            ],
            [
                'color' => 'primary',
                'label' => 'Entes públicos que reportaron en extemporáneo',
                'value' => $extemporaneo,
            ],
        ];

        return ['stats' => $stats, 'entes' => $entes, 'noCumplieron' => $noCumplieron];
    }

    /**
     * Genera el ACUSE (PDF) de un acuse del periodo informado.
     * Usa la vista admin.informeQuincenal.pdf_acuse.
     *  - Si barryvdh/laravel-dompdf está instalado: sin parámetros muestra la VISTA PREVIA del PDF
     *    y con ?descargar=1 lo descarga.
     *  - Si no, muestra la vista y el navegador genera/descarga el PDF (html2pdf), tal como
     *    lo contempla la propia plantilla (variable $usandoDompdf).
     */
    public function descargarAcuse(Request $request, $id)
    {
        // Solo registros con estatus = true (los demás están desactivados / borrados lógicamente)
        $activos = fn($q) => $q->where('estatus', true);

        $acuse = Acuse::with([
                'institucion'        => $activos,
                'servidorespublicos' => $activos,
                'personasfisicas'    => $activos,
                'personasmorales'    => $activos,
            ])
            ->where('estatus', true)
            ->findOrFail($id);

        // Periodo del acuse (la plantilla lo lee con $acuse->periodo)
        $periodo = Periodo::where('estatus', true)->find($acuse->periodo_id);
        abort_if(!$periodo, 404);
        $acuse->setRelation('periodo', $periodo);

        $esExtemporaneo = ((int) $acuse->estado_reporte_acuse === 2);
        $tipoAcuseTexto = ((int) $acuse->tipo_acuse === 1) ? 'Faltas Graves' : 'Faltas No Graves';
        $fechaRecepcion = $acuse->created_at ? $acuse->created_at->format('d/m/Y H:i:s') : 'N/A';
        $nombreArchivo  = 'Acuse_Informe_Quincenal_' . $acuse->id . '.pdf';

        $datos = [
            'acuse'          => $acuse,
            'detalles'       => $this->armarDetallesAcuse($acuse),
            'esExtemporaneo' => $esExtemporaneo,
            'tipoAcuseTexto' => $tipoAcuseTexto,
            'fechaRecepcion' => $fechaRecepcion,
            'nombreArchivo'  => $nombreArchivo,
            'logoIzquierdo'  => $this->logoBase64('Logo2.png'),
            'logoDerecho'    => $this->logoBase64('logo_sesaeqroo.png'),
        ];

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView(
                    'admin.informeQuincenal.pdf_acuse',
                    $datos + ['usandoDompdf' => true]
                )
                ->setPaper('letter', 'portrait')
                ->setOptions(['isRemoteEnabled' => true]); // para el QR (quickchart.io)

            // ?descargar=1 -> descarga el archivo; sin el parámetro -> vista previa en el navegador
            return $request->boolean('descargar') ? $pdf->download($nombreArchivo) : $pdf->stream($nombreArchivo);
        }

        return view('admin.informeQuincenal.pdf_acuse', $datos + ['usandoDompdf' => false]);
    }

    /**
     * Arma el detalle de cada sancionado (servidores públicos, personas físicas y morales)
     * ligado al acuse, con los campos que espera la plantilla del PDF.
     */
    private function armarDetallesAcuse($acuse)
    {
        $ente = $acuse->institucion ? $acuse->institucion->nombre : 'N/A';
        $detalles = collect();

        // Servidores públicos
        $servidores = $acuse->servidorespublicos->where('estatus', true);
        $sancionesSp = DB::table('sanciones_servidores')
            ->whereIn('servidor_publico_id', $servidores->pluck('id'))
            ->get()->groupBy('servidor_publico_id');

        foreach ($servidores as $s) {
            $detalles->push((object) array_merge($this->camposComunes($s, $ente), [
                'tipo_label'           => 'Servidor público',
                'tipo_sujeto'          => 'servidor_publico',
                'nombre_completo'      => trim("{$s->nombre} {$s->primer_apellido} {$s->segundo_apellido}"),
                'identificador_fiscal' => $s->rfc ?: 'N/A',
                'curp_datos'           => $s->curp ?: 'N/A',
                'sexo'                 => $s->sexo ?: 'N/A',
                'tipo_sancion'         => $this->nombresSanciones($sancionesSp->get($s->id)),
            ]));
        }

        // Personas físicas
        $fisicas = $acuse->personasfisicas->where('estatus', true);
        $sancionesPf = DB::table('sanciones_fisicas')
            ->whereIn('persona_fisica_id', $fisicas->pluck('id'))
            ->get()->groupBy('persona_fisica_id');

        foreach ($fisicas as $p) {
            $detalles->push((object) array_merge($this->camposComunes($p, $ente), [
                'tipo_label'           => 'Persona física',
                'tipo_sujeto'          => 'persona_fisica',
                'nombre_completo'      => trim("{$p->nombre} {$p->primer_apellido} {$p->segundo_apellido}"),
                'identificador_fiscal' => $p->rfc ?: 'N/A',
                'curp_datos'           => $p->curp ?: 'N/A',
                'sexo'                 => 'N/A',
                'tipo_sancion'         => $this->nombresSanciones($sancionesPf->get($p->id)),
            ]));
        }

        // Personas morales
        $morales = $acuse->personasmorales->where('estatus', true);
        $sancionesPm = DB::table('sanciones_morales')
            ->whereIn('persona_moral_id', $morales->pluck('id'))
            ->get()->groupBy('persona_moral_id');

        foreach ($morales as $m) {
            $detalles->push((object) array_merge($this->camposComunes($m, $ente), [
                'tipo_label'           => 'Persona moral',
                'tipo_sujeto'          => 'persona_moral',
                'nombre_completo'      => $m->nombre_razon_social,
                'identificador_fiscal' => $m->rfc_razon_social ?: 'N/A',
                'curp_datos'           => 'N/A',
                'sexo'                 => 'N/A',
                'tipo_sancion'         => $this->nombresSanciones($sancionesPm->get($m->id)),
                'representante'        => trim("{$m->nombre_representante} {$m->primer_apellido_representante} {$m->segundo_apellido_representante}") ?: 'N/A',
                'curp_representante'   => $m->curp_representante ?: 'N/A',
                'rfc_representante'    => $m->rfc_repesentante ?: 'N/A', // (sic) así se llama la columna en la BD
                'objeto_social'        => $m->objeto_social ?: 'N/A',
            ]));
        }

        return $detalles;
    }

    /** Campos que comparten los tres tipos de sancionado. */
    private function camposComunes($r, $ente)
    {
        $partesNormativa = array_filter([
            $r->nombre_normatividad,
            $r->articulo ? 'Artículo ' . $r->articulo : null,
            $r->fraccion ? 'Fracción ' . $r->fraccion : null,
        ]);

        return [
            'expediente'            => $r->expediente,
            'ente_publico'          => $ente,
            'puesto'                => 'N/A', // la BD no guarda puesto/cargo
            'falta'                 => $r->falta_cometida,
            'articulo_txt'          => $partesNormativa ? implode(', ', $partesNormativa) : 'N/A',
            'inhabilitacion'        => $this->textoInhabilitacion($r),
            'f_resolucion'          => $this->fechaTexto($r->fecha_resolucion),
            'f_notificacion'        => $this->fechaTexto($r->fecha_notificacion),
            'f_firme'               => $this->fechaTexto($r->fecha_resolucion_firme),
            'f_notificacion_firme'  => $this->fechaTexto($r->fecha_notificacion_firme),
            'referencia_s3'         => $r->id_referencia_s3,
            // valores por defecto para que la plantilla nunca falle
            'representante'         => 'N/A',
            'curp_representante'    => 'N/A',
            'rfc_representante'     => 'N/A',
            'objeto_social'         => 'N/A',
        ];
    }

    private function nombresSanciones($sanciones)
    {
        if (!$sanciones || $sanciones->isEmpty()) {
            return 'N/A';
        }
        return $sanciones->pluck('nombre')->implode(', ');
    }

    private function fechaTexto($fecha)
    {
        return $fecha ? Carbon::parse($fecha)->format('d/m/Y') : 'N/A';
    }

    private function textoInhabilitacion($r)
    {
        if ((int) $r->es_inhabilitado !== 1) {
            return 'No aplica';
        }

        $partes = [];
        if ($r->inhabilitacion_anios)  $partes[] = $r->inhabilitacion_anios . ' año(s)';
        if ($r->inhabilitacion_meses)  $partes[] = $r->inhabilitacion_meses . ' mes(es)';
        if ($r->inhabilitacion_dias)   $partes[] = $r->inhabilitacion_dias . ' día(s)';

        $texto = $partes ? implode(', ', $partes) : 'Sí';
        if ($r->inhabilitacion_inicio && $r->inhabilitacion_final) {
            $texto .= ' (del ' . $this->fechaTexto($r->inhabilitacion_inicio) . ' al ' . $this->fechaTexto($r->inhabilitacion_final) . ')';
        }
        return $texto;
    }

    /**
     * Busca un logo dentro de /public y lo regresa en base64 (data URI), de modo que
     * se vea igual en dompdf y en el navegador (html2pdf) sin depender de URLs.
     * Busca primero en carpetas comunes y, si no lo encuentra, recorre /public.
     */
    private function logoBase64($nombreArchivo)
    {
        $carpetas = ['', 'images', 'img', 'assets/images', 'assets/img', 'assets/static/images', 'assets/compiled/png'];
        $ruta = null;

        foreach ($carpetas as $carpeta) {
            $candidata = public_path(trim($carpeta . '/' . $nombreArchivo, '/'));
            if (is_file($candidata)) {
                $ruta = $candidata;
                break;
            }
        }

        if (!$ruta) {
            $iterador = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(public_path(), \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterador as $archivo) {
                if ($archivo->isFile() && strcasecmp($archivo->getFilename(), $nombreArchivo) === 0) {
                    $ruta = $archivo->getPathname();
                    break;
                }
            }
        }

        if (!$ruta) {
            return null; // la plantilla simplemente no muestra el logo
        }

        $extension = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
        $mime = $extension === 'svg' ? 'image/svg+xml' : 'image/' . ($extension === 'jpg' ? 'jpeg' : $extension);

        return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($ruta));
    }
}
