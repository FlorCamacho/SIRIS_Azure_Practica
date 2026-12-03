<?php

namespace App\Http\Controllers\Enlace\PanelInformativo;

use App\Http\Controllers\Controller;
use App\Models\Periodo;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;


class PanelInformativoEnlaceController extends Controller
{
    /**
     * Despliega la vista del formulario de informe quincenal.
     */
    public function index()
    {
    $hoy = Carbon::now();
    $usuario = Auth::user();
    $institucionId = $usuario->institucion_id;
    $subtipo = (int) $usuario->subtipo;

    abort_unless(in_array($subtipo, [1, 2], true), 403);

    $periodos = Periodo::with(['acuses' => function($query) use ($institucionId, $subtipo) {
            $query->where('institucion_id', $institucionId)
                  ->where('tipo_acuse', $subtipo);
        }])
        ->where('fecha_inicial', '<=', $hoy->format('Y-m-d')) 
        ->orderBy('fecha_inicial', 'desc')
        ->get();

    $periodos->each(function ($periodo) use ($hoy) {
        $acuse = $periodo->acuses->first();
        
        if ($acuse) {
            $fechaReporte = Carbon::parse($acuse->fecha_reporte_acuse);
            $fechaLimite = Carbon::parse($periodo->fecha_reporte_final);

            if ($fechaReporte->greaterThan($fechaLimite)) {
                $periodo->estatus_texto = 'Extemporáneo';
                $periodo->estatus_color = 'warning';
            } else {
                $periodo->estatus_texto = 'Normal';
                $periodo->estatus_color = 'primary';
            }
            $periodo->fecha_envio_real = $fechaReporte->format('d/m/Y');
        } else {
            $periodo->estatus_texto = 'No reportado';
            $periodo->estatus_color = 'danger';
            $periodo->fecha_envio_real = 'Sin fecha';
        }
    });

    $periodoActivo = Periodo::where('fecha_inicial', '<=', $hoy->format('Y-m-d'))
                            ->where('fecha_final', '>=', $hoy->format('Y-m-d'))
                            ->first();
    
    $periodoVigente = $periodoActivo ? $periodoActivo->descripcion : 'Sin periodo activo';
    $fechaVencimiento = $periodoActivo ? Carbon::parse($periodoActivo->fecha_final)->format('d/m/Y') : 'N/A';

    $informesNoReportados = Periodo::where('fecha_reporte_final', '<', $hoy->format('Y-m-d'))
        ->whereDoesntHave('acuses', function($query) use ($institucionId, $subtipo) {
            $query->where('institucion_id', $institucionId)
                  ->where('tipo_acuse', $subtipo);
        })
        ->count();

    return view('enlace.panelInformativo.index', compact(
        'periodos', 'periodoVigente', 'fechaVencimiento', 'informesNoReportados', 'subtipo'
    ));
    }
}
