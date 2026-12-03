<?php

namespace App\Http\Controllers\Enlace\ConsultarInformes;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Acuse;
use App\Models\Periodo;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class ConsultarInformesController extends Controller
{
    /**
     * Determina el ID de la institución a la que pertenece el usuario autenticado
     * a partir de la columna institucion_id y el tipo de usuario en la base de datos.
     */
    private function obtenerInstitucionUsuario(): ?int
    {
        $user = Auth::user();
        if (!$user) {
            return null;
        }

        // Identificación por tipo de usuario (2 = Enlace) y columna institucion_id en BD
        if ((int) $user->tipo === 2 && !empty($user->institucion_id)) {
            return (int) $user->institucion_id;
        }

        return !empty($user->institucion_id) ? (int) $user->institucion_id : null;
    }

    /**
     * Determina los tipos de acuse permitidos para el usuario autenticado según
     * el ámbito de competencia de su institución y su subtipo de usuario en BD.
     *
     * ambito_competencia = true (1)  -> Aplica resolución de faltas graves (1) y faltas no graves (2)
     * ambito_competencia = false (0) -> Solo aplica 1 tipo de falta según subtipo (por defecto 2 = Faltas no graves)
     */
    private function obtenerTiposAcuseDisponibles(): array
    {
        $user = Auth::user();
        $institucion = $user?->institucion;
        $ambitoCompetencia = (bool) ($institucion?->ambito_competencia ?? false);

        if ($ambitoCompetencia) {
            return [
                1 => 'Faltas graves',
                2 => 'Faltas no graves',
            ];
        }

        // Cuando ambito_competencia es false, la institución solo tiene 1 tipo de falta (Faltas no graves = 2)
        $subtipoUsuario = (int) ($user?->subtipo ?? 2);
        $tipoUnico = ($subtipoUsuario === 1) ? 1 : 2;

        return [
            $tipoUnico => $tipoUnico === 1 ? 'Faltas graves' : 'Faltas no graves',
        ];
    }

    /**
     * Evalúa dinámicamente si un acuse es extemporáneo comparando su fecha de envío/reporte
     * contra la fecha límite del período correspondiente.
     */
    private function esAcuseExtemporaneo(Acuse $acuse): bool
    {
        if ((int) $acuse->estado_reporte_acuse === 2) {
            return true;
        }

        if ($acuse->periodo && ($acuse->periodo->fecha_reporte_final || $acuse->periodo->fecha_final)) {
            $fechaLimite = Carbon::parse($acuse->periodo->fecha_reporte_final ?? $acuse->periodo->fecha_final)->endOfDay();
            $fechaEnvio = $acuse->created_at ? Carbon::parse($acuse->created_at) : null;
            $fechaReporte = $acuse->fecha_reporte_acuse ? Carbon::parse($acuse->fecha_reporte_acuse)->endOfDay() : null;

            if (($fechaEnvio && $fechaEnvio->greaterThan($fechaLimite)) || ($fechaReporte && $fechaReporte->greaterThan($fechaLimite))) {
                return true;
            }
        }

        return false;
    }

    public function index(Request $request)
    {
        Carbon::setLocale('es');

        // 1. Obtener la institución y el ámbito de competencia del usuario autenticado desde BD
        $user = Auth::user();
        $institucionId = $this->obtenerInstitucionUsuario();
        $ambito_competencia = (bool) ($user?->institucion?->ambito_competencia ?? false);
        $tipos_acuse_disponibles = $this->obtenerTiposAcuseDisponibles();
        $tiposPermitidosIds = array_keys($tipos_acuse_disponibles);

        // 2. Determinar el ejercicio actual (año en curso)
        $anioActual = (int) Carbon::now()->year;

        // 3. Extraemos SOLO los años que tienen acuses para la institución del usuario actual
        $ejerciciosQuery = Acuse::join('periodos', 'acuses.periodo_id', '=', 'periodos.id')
            ->select('periodos.ejercicio as ejercicio')
            ->distinct();

        if ($institucionId) {
            $ejerciciosQuery->where('acuses.institucion_id', $institucionId)
                ->whereIn('acuses.tipo_acuse', $tiposPermitidosIds);
        } else {
            $ejerciciosQuery->whereRaw('1 = 0');
        }

        $ejerciciosDb = $ejerciciosQuery->orderBy('ejercicio', 'desc')->pluck('ejercicio')->toArray();

        // El año que está transcurriendo en el momento siempre debe estar primero en la lista
        if (!in_array($anioActual, $ejerciciosDb)) {
            array_unshift($ejerciciosDb, $anioActual);
        }
        rsort($ejerciciosDb);
        $ejercicios_disponibles = array_values(array_unique($ejerciciosDb));

        // 4. Capturamos los filtros de la URL (por defecto se muestra el año en curso)
        $ejercicio_filtro = $request->input('ejercicio');
        if (!$ejercicio_filtro) {
            $ejercicio_filtro = $anioActual;
        }

        // 5. Extraemos SOLO los meses que tienen acuses para la institución del usuario actual en este ejercicio
        $mapa_meses = [
            1 => 'ENERO', 2 => 'FEBRERO', 3 => 'MARZO', 4 => 'ABRIL',
            5 => 'MAYO', 6 => 'JUNIO', 7 => 'JULIO', 8 => 'AGOSTO',
            9 => 'SEPTIEMBRE', 10 => 'OCTUBRE', 11 => 'NOVIEMBRE', 12 => 'DICIEMBRE'
        ];

        $mesesQuery = Acuse::join('periodos', 'acuses.periodo_id', '=', 'periodos.id')
            ->when($ejercicio_filtro, function ($q) use ($ejercicio_filtro) {
                $q->where('periodos.ejercicio', $ejercicio_filtro);
            });

        if ($institucionId) {
            $mesesQuery->where('acuses.institucion_id', $institucionId)
                ->whereIn('acuses.tipo_acuse', $tiposPermitidosIds);
        } else {
            $mesesQuery->whereRaw('1 = 0');
        }

        $mesesDb = $mesesQuery
            ->select('periodos.mes as mes')
            ->distinct()
            ->orderBy('mes', 'asc')
            ->pluck('mes')
            ->toArray();

        $meses_disponibles = [];
        foreach ($mesesDb as $m) {
            if (isset($mapa_meses[$m])) {
                $meses_disponibles[] = $mapa_meses[$m];
            }
        }

        $periodo_filtro = $request->input('periodo');
        $tipo_acuse_filtro = $request->input('tipo_acuse');

        // 6. Construir la consulta de Acuses con las relaciones (filtrada por institución y ámbito de competencia)
        $query = Acuse::with(['institucion', 'periodo']);

        if ($institucionId) {
            $query->where('institucion_id', $institucionId)
                ->whereIn('tipo_acuse', $tiposPermitidosIds);
        } else {
            $query->whereRaw('1 = 0');
        }

        // Aplicar filtro por AÑO / EJERCICIO (inicia en el año en curso)
        if ($ejercicio_filtro) {
            $query->whereHas('periodo', function ($q) use ($ejercicio_filtro) {
                $q->where('ejercicio', $ejercicio_filtro);
            });
        }

        // Aplicar filtro por MES si fue seleccionado
        if ($periodo_filtro) {
            $mes_numero = array_search(strtoupper($periodo_filtro), $mapa_meses);
            if ($mes_numero) {
                $query->whereHas('periodo', function ($q) use ($mes_numero) {
                    $q->where('mes', $mes_numero);
                });
            }
        }

        // Aplicar filtro por TIPO DE ACUSE (según ámbito de competencia de la institución)
        if ($tipo_acuse_filtro && in_array((int) $tipo_acuse_filtro, $tiposPermitidosIds, true)) {
            $query->where('tipo_acuse', (int) $tipo_acuse_filtro);
        }

        // Ordenar de manera ascendente por período (Enero 01-15 = 1, Enero 16-31 = 2, etc.)
        $informes = $query
            ->orderBy('periodo_id', 'asc')
            ->orderBy('tipo_acuse', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        return view('enlace.consultarInformes.index', compact(
            'informes',
            'ejercicios_disponibles',
            'meses_disponibles',
            'ejercicio_filtro',
            'ambito_competencia',
            'tipos_acuse_disponibles'
        ));
    }

    /**
     * Genera y exporta el PDF dinámico del acuse con su tipo y estatus correspondiente,
     * validando que pertenezca exclusivamente al Ente Público del usuario autenticado.
     */
    public function descargarPdf($id)
    {
        Carbon::setLocale('es');

        $institucionId = $this->obtenerInstitucionUsuario();
        if (!$institucionId) {
            abort(403, 'No tiene un Ente Público asignado para consultar este acuse.');
        }

        $tiposPermitidosIds = array_keys($this->obtenerTiposAcuseDisponibles());

        $acuse = Acuse::with([
            'institucion',
            'periodo',
            'servidorespublicos.sanciones',
            'personasfisicas.sanciones',
            'personasmorales.sanciones',
        ])
            ->where('institucion_id', $institucionId)
            ->whereIn('tipo_acuse', $tiposPermitidosIds)
            ->findOrFail($id);

        // Determinar dinámicamente si es extemporáneo según fecha de envío/reporte vs fecha límite del período
        $esExtemporaneo = $this->esAcuseExtemporaneo($acuse);

        // Determinar texto del tipo de acuse (misma base que SancionadosReporteController)
        $tipoAcuseTexto = match ((int) $acuse->tipo_acuse) {
            1 => 'Faltas Graves',
            2 => 'Faltas No Graves',
            default => 'General',
        };

        $tipoAcuseSlug = match ((int) $acuse->tipo_acuse) {
            1 => 'FALTAS_GRAVES',
            2 => 'FALTAS_NO_GRAVES',
            default => 'GENERAL',
        };

        // Formato de fecha de recepción
        $fechaRecepcion = $acuse->created_at
            ? Carbon::parse($acuse->created_at)->format('d/m/Y H:i:s')
            : ($acuse->fecha_reporte_acuse ? Carbon::parse($acuse->fecha_reporte_acuse)->format('d/m/Y H:i:s') : date('d/m/Y H:i:s'));

        // Armar colección de detalles de sancionados asociados al acuse (misma estructura que Sancionados)
        $detalles = collect();

        foreach ($acuse->servidorespublicos ?? [] as $sp) {
            $detalles->push($this->mapearSancionado($sp, 'servidor_publico', 'SERVIDOR PÚBLICO', $acuse));
        }

        foreach ($acuse->personasfisicas ?? [] as $pf) {
            $detalles->push($this->mapearSancionado($pf, 'persona_fisica', 'PERSONA FÍSICA', $acuse));
        }

        foreach ($acuse->personasmorales ?? [] as $pm) {
            $detalles->push($this->mapearSancionado($pm, 'persona_moral', 'PERSONA MORAL', $acuse));
        }

        $folioLimpio = str_replace(['/', '\\'], '-', $acuse->validacion_acuse ?? $acuse->id);
        $nombreArchivo = "Acuse_Informe_Quincenal_{$tipoAcuseSlug}_{$folioLimpio}.pdf";

        $pdfClass = 'Barryvdh\\DomPDF\\Facade\\Pdf';
        if (class_exists($pdfClass)) {
            $usandoDompdf = true;
            $pdf = $pdfClass::loadView('enlace.sancionados.pdf_acuse', compact(
                'acuse',
                'esExtemporaneo',
                'tipoAcuseTexto',
                'fechaRecepcion',
                'nombreArchivo',
                'usandoDompdf',
                'detalles'
            ))
            ->setOption(['isRemoteEnabled' => true])
            ->setPaper('letter', 'portrait');

            return $pdf->download($nombreArchivo);
        }

        $usandoDompdf = false;
        return view('enlace.sancionados.pdf_acuse', compact(
            'acuse',
            'esExtemporaneo',
            'tipoAcuseTexto',
            'fechaRecepcion',
            'nombreArchivo',
            'usandoDompdf',
            'detalles'
        ));
    }

    /**
     * Mapea un registro sancionado al formato esperado por la vista base enlace.sancionados.pdf_acuse.
     */
    private function mapearSancionado($model, string $tipoSujeto, string $tipoLabel, Acuse $acuse): object
    {
        $esMoral = $tipoSujeto === 'persona_moral';

        $nombre = $esMoral
            ? ($model->nombre_razon_social ?? '')
            : trim(($model->nombre ?? '') . ' ' . ($model->primer_apellido ?? '') . ' ' . ($model->segundo_apellido ?? ''));
        $nombre = trim(preg_replace('/\s+/', ' ', $nombre));

        $tipoSancion = $model->relationLoaded('sanciones')
            ? $model->sanciones->pluck('nombre')->filter()->implode(', ')
            : optional($model->sanciones()->first())->nombre;

        $sustento = trim(implode(' ', array_filter([
            $model->nombre_normatividad ?? null,
            $model->articulo ?? null,
            $model->fraccion ?? null,
        ])));

        $partesInhabilitacion = array_filter([
            $model->inhabilitacion_anios ? $model->inhabilitacion_anios . ' año(s)' : null,
            $model->inhabilitacion_meses ? $model->inhabilitacion_meses . ' mes(es)' : null,
            $model->inhabilitacion_dias ? $model->inhabilitacion_dias . ' día(s)' : null,
        ]);

        $inhabilitacion = !empty($partesInhabilitacion)
            ? implode(', ', $partesInhabilitacion)
            : 'No aplica';

        if ($model->inhabilitacion_inicio || $model->inhabilitacion_final) {
            $inhabilitacion .= ' (' . $this->formatearFecha($model->inhabilitacion_inicio)
                . ' al ' . $this->formatearFecha($model->inhabilitacion_final) . ')';
        }

        $representante = 'N/A';
        if ($esMoral) {
            $representante = trim(implode(' ', array_filter([
                $model->nombre_representante ?? null,
                $model->primer_apellido_representante ?? null,
                $model->segundo_apellido_representante ?? null,
            ])));
            $representante = $representante !== '' ? mb_strtoupper($representante, 'UTF-8') : 'N/A';
        }

        return (object) [
            'expediente'           => $model->expediente ?? 'S/N',
            'tipo_label'           => $tipoLabel,
            'tipo_sujeto'          => $tipoSujeto,
            'nombre_completo'      => $nombre !== '' ? mb_strtoupper($nombre, 'UTF-8') : 'N/A',
            'identificador_fiscal' => $esMoral
                ? ($model->rfc_razon_social ?? 'N/A')
                : ($model->rfc ?? 'N/A'),
            'curp_datos'           => $esMoral ? 'N/A' : ($model->curp ?? 'N/A'),
            'ente_publico'         => $acuse->institucion->nombre ?? 'N/A',
            'puesto'               => $model->puesto_cargo ?? $model->puesto ?? 'No aplica / Contratista',
            'sexo'                 => $model->sexo ?? 'N/A',
            'tipo_sancion'         => $tipoSancion ?: ($model->tipo_sancion ?? 'SANCIONADO'),
            'falta'                => $model->falta_cometida ?? 'N/A',
            'articulo_txt'         => $sustento !== '' ? $sustento : 'N/A',
            'f_resolucion'         => $this->formatearFecha($model->fecha_resolucion),
            'f_notificacion'       => $this->formatearFecha($model->fecha_notificacion),
            'f_firme'              => $this->formatearFecha($model->fecha_resolucion_firme),
            'f_notificacion_firme' => $this->formatearFecha($model->fecha_notificacion_firme),
            'inhabilitacion'       => $inhabilitacion,
            'representante'        => $representante,
            'curp_representante'   => $esMoral ? ($model->curp_representante ?? 'N/A') : 'N/A',
            'rfc_representante'    => $esMoral ? ($model->rfc_repesentante ?? 'N/A') : 'N/A',
            'objeto_social'        => $esMoral ? ($model->objeto_social ?? 'N/A') : 'N/A',
            'referencia_s3'        => $model->id_referencia_s3 ?? $acuse->validacion_acuse ?? 'N/A',
        ];
    }

    private function formatearFecha($fecha): string
    {
        if (empty($fecha)) {
            return 'N/A';
        }

        try {
            return Carbon::parse($fecha)->format('d/m/Y');
        } catch (\Exception $e) {
            return (string) $fecha;
        }
    }
}
