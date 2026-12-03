<?php

namespace App\Http\Controllers\Admin\InformeQuincenal;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use App\Models\Institucion;
use App\Models\Periodo;
use App\Models\Acuse;
use Carbon\Carbon;

class InformeEnteController extends Controller
{
    /*
    *Modifico Madox Que
    *
    *Modificaciones:
    *-Separa la carga inicial de la búsqueda.
    *-Inicializa la vista sin consultar acuses y envía informes como colección vacía.
    *-Carga los catálogos y las tarjetas iniciales en cero.
    */
    public function index()
    {
        return view('admin.informeQuincenal.entepublico', array_merge(
            $this->catalogos(),
            [
                'informes' => collect(),
                'cards' => $this->tarjetasIniciales(),
            ]
        ));
    }

    /*
    *Modifico Madox Que
    *
    *Modificaciones:
    *-Implementa la búsqueda mediante POST con ejercicio y ente público obligatorios, y mes opcional.
    *-Valida que el ente público seleccionado tenga estatus igual a 1.
    *-Filtra los acuses, instituciones y periodos con estatus igual a 1.
    *-Filtra por institución, ejercicio, mes cuando se selecciona y tipos permitidos según ambito_competencia.
    *-Calcula reportes a tiempo, extemporáneos y cumplimiento sobre los periodos activos consultados.
    *-Expone el ID del acuse para el enlace de descarga del PDF.
    *-Envía el ente público seleccionado para mostrarlo como título del resultado.
    *-Devuelve la vista con catálogos, informes y tarjetas calculadas.
    */
    public function buscar(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'anio' => 'required|integer',
            'mes' => 'nullable|integer|between:1,12',
            'proveedor' => 'required|integer|exists:instituciones,id,estatus,1',
        ], [
            'anio.required' => 'El EJERCICIO es un dato obligatorio.',
            'anio.integer' => 'El EJERCICIO debe ser un valor válido.',
            'mes.integer' => 'El MES debe ser un valor válido.',
            'mes.between' => 'El MES debe estar comprendido entre 1 y 12.',
            'proveedor.required' => 'El ENTE PÚBLICO proveedor de información es un dato obligatorio.',
            'proveedor.integer' => 'El ENTE PÚBLICO seleccionado no es un valor válido.',
            'proveedor.exists' => 'El ENTE PÚBLICO seleccionado no se encuentra registrado o está inactivo.',
        ]);

        if ($validator->fails()) {
            return redirect()->route('informe-ente')->withErrors($validator)->withInput();
        }

        $institucion = Institucion::where('estatus', 1)->findOrFail($request->proveedor);

        $tiposAcuse = $institucion->ambito_competencia ? [1, 2] : [2];

        $acuses = Acuse::where('estatus', 1)
            ->where('institucion_id', $institucion->id)
            ->whereIn('tipo_acuse', $tiposAcuse)
            ->withWhereHas('institucion', fn ($institucion) => $institucion->where('estatus', 1))
            ->withWhereHas('periodo', function ($periodo) use ($request) {
                $periodo->where('estatus', 1)
                    ->where('ejercicio', $request->anio)
                    ->when($request->filled('mes'), function ($query) use ($request) {
                        $query->where('mes', $request->mes);
                    });
            })
            ->get()
            ->sortByDesc(function ($acuse) {
                return sprintf(
                    '%s-%02d',
                    $acuse->fecha_reporte_acuse ? $acuse->fecha_reporte_acuse->format('Y-m-d') : '0000-00-00',
                    $acuse->tipo_acuse
                );
            })
            ->values();

        $informes = $acuses->map(function ($acuse) {
            return [
                'id' => $acuse->id,
                'periodo' => $acuse->periodo->descripcion,
                'registros' => $acuse->total_registros,
                'fecha' => $acuse->fecha_reporte_acuse
                    ? Carbon::parse($acuse->fecha_reporte_acuse)->format('d/m/Y')
                    : 'Sin reporte',
                'estatus' => (int) $acuse->estado_reporte_acuse === 2 ? 'Extemporáneo' : 'Normal',
            ];
        });

        $reportesATiempo = $acuses
            ->filter(fn ($acuse) => (int) $acuse->estado_reporte_acuse === 1)
            ->count();

        $reportesExtemporaneos = $acuses
            ->filter(fn ($acuse) => (int) $acuse->estado_reporte_acuse === 2)
            ->count();

        $acusesPorPeriodo = $institucion->ambito_competencia ? 2 : 1;
        $periodosEsperados = Periodo::where('estatus', 1)
            ->where('ejercicio', $request->anio)
            ->when($request->filled('mes'), function ($query) use ($request) {
                $query->where('mes', $request->mes);
            })
            ->count();
        $acusesEsperados = $acusesPorPeriodo * $periodosEsperados;

        $porcentajeCumplimiento = $acusesEsperados > 0 ? min(
            100,
            (int) round(($reportesATiempo / $acusesEsperados) * 100)
        ) : 0;

        $cards = [
            ['color' => 'warning', 'label' => 'Porcentaje de cumplimiento', 'valor' => $porcentajeCumplimiento . '%'],
            ['color' => 'info', 'label' => 'Reportes a tiempo', 'valor' => $reportesATiempo],
            ['color' => 'primary', 'label' => 'Reportes extemporáneos', 'valor' => $reportesExtemporaneos],
        ];

        return view('admin.informeQuincenal.entepublico', array_merge(
            $this->catalogos(),
            compact('informes', 'cards', 'institucion')
        ));
    }

    /*
    *Modifico Madox Que
    *
    *Modificaciones:
    *-Agrega la carga del acuse para la generación del PDF en el navegador.
    *-Obtiene el acuse y sus relaciones de institución y periodo solamente con estatus igual a 1.
    *-Devuelve la vista admin.informeQuincenal.pdf con los datos del acuse.
    */
    public function exportarAcusePdf($id)
    {
        $acuse = Acuse::where('estatus', 1)
            ->withWhereHas('institucion', fn ($institucion) => $institucion->where('estatus', 1))
            ->withWhereHas('periodo', fn ($periodo) => $periodo->where('estatus', 1))
            ->findOrFail($id);

        $folioLimpio = str_replace(['/', '\\'], '-', $acuse->validacion_acuse ?? $acuse->id);
        $nombreArchivo = 'Acuse_Informe_Quincenal_' . $folioLimpio . '.pdf';

        return view('admin.informeQuincenal.pdf', [
            'acuse' => $acuse,
            'nombreArchivo' => $nombreArchivo,
            'esExtemporaneo' => (int) $acuse->estado_reporte_acuse === 2,
        ]);
    }

    /*
    *Modifico Madox Que
    *
    *Modificaciones:
    *-Centraliza la obtención de años, meses y entes públicos para los filtros.
    *-Obtiene los ejercicios de periodos y los entes públicos solamente con estatus igual a 1.
    */
    private function catalogos(): array
    {
        $anios = Periodo::where('estatus', 1)->distinct()->orderBy('ejercicio', 'desc')->pluck('ejercicio');

        $meses = [
            1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
            5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
            9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
        ];

        $proveedores = Institucion::where('estatus', 1)->orderBy('nombre')->get();

        return compact('anios', 'meses', 'proveedores');
    }

    /*
    *Modifico Madox Que
    *
    *Modificaciones:
    *-Agrega las tarjetas iniciales con valores en cero para la carga sin búsqueda.
    */
    private function tarjetasIniciales(): array
    {
        return [
            ['color' => 'warning', 'label' => 'Porcentaje de cumplimiento', 'valor' => '0%'],
            ['color' => 'info', 'label' => 'Reportes a tiempo', 'valor' => '0'],
            ['color' => 'primary', 'label' => 'Reportes extemporáneos', 'valor' => '0'],
        ];
    }
}
