<?php

namespace App\Http\Controllers\Enlace\Sancionados;

use App\Http\Controllers\Controller;
use App\Models\Acuse;
use App\Models\PersonasFisica; // O tu modelo correspondiente
use App\Models\PersonasMoral;
use App\Models\ServidoresPublico;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class SancionadosReporteController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $institucionId = $user->institucion_id;
        $tipoAcuse = $this->tipoAcusePermitido($user);

        $acuses = Acuse::with(['institucion', 'periodo'])
            ->where('institucion_id', $institucionId)
            ->where('tipo_acuse', $tipoAcuse)
            ->orderBy('id', 'desc')
            ->get();

        $sancionados = collect();

        $meses = [
            1 => 'ENERO', 2 => 'FEBRERO', 3 => 'MARZO', 4 => 'ABRIL',
            5 => 'MAYO', 6 => 'JUNIO', 7 => 'JULIO', 8 => 'AGOSTO',
            9 => 'SEPTIEMBRE', 10 => 'OCTUBRE', 11 => 'NOVIEMBRE', 12 => 'DICIEMBRE',
        ];

        foreach ($acuses as $acuse) {
            if ($acuse->periodo) {
                $anioFila = $acuse->periodo->ejercicio ?? $acuse->periodo->anio ?? ($acuse->created_at ? $acuse->created_at->format('Y') : '');
                $numMes = $acuse->periodo->mes ?? ($acuse->created_at ? $acuse->created_at->month : null);
                $mesFila = $numMes ? ($meses[(int) $numMes] ?? '') : '';
            } else {
                $fechaRaw = $acuse->fecha_reporte_acuse ?? $acuse->created_at;
                $fecha = $fechaRaw ? Carbon::parse($fechaRaw) : null;
                $anioFila = $fecha ? $fecha->format('Y') : '';
                $mesFila = $fecha ? ($meses[$fecha->month] ?? '') : '';
            }

            $tipoAcuseLabel = $acuse->tipo_acuse == 1 ? 'FALTAS GRAVES (FG)' : 'FALTAS NO GRAVES (FNG)';

            $sancionados->push((object) [
                'id' => $acuse->id,
                'expediente' => $acuse->validacion_acuse ?? ('ACUSE-S3-'.$acuse->id),
                'nombre_completo' => 'ACUSE DE INFORME QUINCENAL - '.$tipoAcuseLabel.' ('.($acuse->periodo->descripcion ?? 'PERIODO').')',
                'ente_publico' => $acuse->institucion->nombre ?? 'N/A',
                'falta' => 'SIN SANCIÓN',
                'tipo_sancion' => 'INFORME QUINCENAL',
                'tipo_label' => 'ACUSE '.($acuse->tipo_acuse == 1 ? 'FG' : 'FNG'),
                'tipo_sujeto' => 'acuse',
                'ejercicio_fila' => $anioFila,
                'mes_fila' => $mesFila,
            ]);
        }

        return view('enlace.sancionados.index', compact('sancionados'));
    }

    /**
     * Muestra la vista detallada dentro del Dashboard (show.blade.php)
     */
    public function show($tipo, $id)
    {
        if ($tipo === 'acuse') {
            $usuario = auth()->user();
            $acuse = Acuse::with(['institucion', 'periodo'])
                ->where('institucion_id', $usuario->institucion_id)
                ->whereIn('tipo_acuse', $this->tiposAcusePermitidos($usuario))
                ->findOrFail($id);

            $tipoAcuseLabel = $acuse->tipo_acuse == 1 ? 'FALTAS GRAVES (FG)' : 'FALTAS NO GRAVES (FNG)';

            // Mapeamos a un objeto uniforme para que encaje dentro de show.blade.php
            $sancionado = (object) [
                'expediente' => $acuse->validacion_acuse ?? ('ACUSE-S3-'.$acuse->id),
                'tipo_label' => 'ACUSE '.($acuse->tipo_acuse == 1 ? 'FG' : 'FNG'),
                'tipo_sujeto' => 'acuse',
                'nombre_completo' => $tipoAcuseLabel.' ('.($acuse->periodo->descripcion ?? 'PERIODO').')',
                'identificador_fiscal' => 'N/A',
                'curp_datos' => 'N/A',
                'ente_publico' => $acuse->institucion->nombre ?? 'N/A',
                'puesto' => 'N/A',
                'tipo_sancion' => 'INFORME QUINCENAL',
                'falta' => 'SIN SANCIÓN',
                'articulo_txt' => 'Bases para el Funcionamiento del SLI S3',
                'f_resolucion' => $acuse->created_at ? $acuse->created_at->format('d/m/Y') : 'N/A',
                'f_notificacion' => 'N/A',
                'f_firme' => 'SI',
                'referencia_s3' => $acuse->validacion_acuse ?? 'N/A',
            ];

            return view('enlace.sancionados.show', compact('sancionado'));
        }

        $sancionado = $this->obtenerSancionado($tipo, $id);

        return view('enlace.sancionados.show', compact('sancionado'));
    }

    /**
     * Atiende la ruta: /enlace/sancionados/expediente/pdf/{tipo}/{id}
     */
    /**
     * Atiende la ruta: /enlace/sancionados/expediente/pdf/{tipo}/{id}
     */
    public function exportarPdf($tipo, $id)
    {
        if ($tipo === 'acuse') {
            return $this->exportarAcusePdf($id);
        }

        $sancionado = $this->obtenerSancionado($tipo, $id);

        // Sanitizar el expediente eliminando '/' y '\' para evitar el error de cabeceras HTTP
        $expedienteLimpio = str_replace(['/', '\\'], '-', $sancionado->expediente ?? 'SN');

        $pdf = Pdf::loadView('enlace.sancionados.pdf_expediente', compact('sancionado'))
            ->setPaper('letter', 'portrait');

        return $pdf->stream("Expediente_{$expedienteLimpio}.pdf");
    }

    /**
     * Atiende la ruta: /enlace/sancionados/acuse/pdf/{id}
     */
    public function exportarAcusePdf($id)
    {
        // Los acuses grandes agregan una página por registro y agotan el límite de memoria por defecto.
        if ((string) ini_get('memory_limit') !== '-1') {
            @ini_set('memory_limit', '512M');
        }
        @set_time_limit(180);

        $usuario = auth()->user();
        $acuse = Acuse::with([
            'institucion',
            'periodo',
            'servidorespublicos' => fn ($query) => $query->where('estatus', true),
            'servidorespublicos.sanciones',
            'personasfisicas' => fn ($query) => $query->where('estatus', true),
            'personasfisicas.sanciones',
            'personasmorales' => fn ($query) => $query->where('estatus', true),
            'personasmorales.sanciones',
        ])
            ->where('institucion_id', $usuario->institucion_id)
            ->where('estatus', true)
            ->whereIn('tipo_acuse', $this->tiposAcusePermitidos($usuario))
            ->findOrFail($id);

        $tipoAcuseTexto = $acuse->tipo_acuse == 1 ? 'Faltas Graves' : 'Faltas No Graves';

        $esExtemporaneo = false;
        if ($acuse->fecha_reporte_acuse && $acuse->periodo && $acuse->periodo->fecha_reporte_final) {
            try {
                $esExtemporaneo = Carbon::parse($acuse->fecha_reporte_acuse)
                    ->gt(Carbon::parse($acuse->periodo->fecha_reporte_final));
            } catch (\Exception $e) {
                $esExtemporaneo = (int) $acuse->estado_reporte_acuse === 2;
            }
        } else {
            $esExtemporaneo = (int) $acuse->estado_reporte_acuse === 2;
        }

        $fechaRecepcion = $acuse->created_at
            ? $acuse->created_at->format('d/m/Y H:i:s')
            : $this->formatearFechaHora($acuse->fecha_reporte_acuse);

        $detalles = collect();

        foreach ($acuse->servidorespublicos as $sp) {
            $detalles->push($this->mapearSancionado($sp, 'servidor_publico', 'SERVIDOR PÚBLICO', $acuse));
        }

        foreach ($acuse->personasfisicas as $pf) {
            $detalles->push($this->mapearSancionado($pf, 'persona_fisica', 'PERSONA FÍSICA', $acuse));
        }

        foreach ($acuse->personasmorales as $pm) {
            $detalles->push($this->mapearSancionado($pm, 'persona_moral', 'PERSONA MORAL', $acuse));
        }

        $usandoDompdf = true;
        $folioLimpio = str_replace(['/', '\\'], '-', $acuse->validacion_acuse ?? $acuse->id);
        $nombreArchivo = "Acuse_Informe_Quincenal_{$folioLimpio}.pdf";

        $pdf = Pdf::loadView('enlace.sancionados.pdf_acuse', compact(
            'acuse',
            'detalles',
            'tipoAcuseTexto',
            'esExtemporaneo',
            'fechaRecepcion',
            'usandoDompdf',
            'nombreArchivo'
        ))
            ->setOption(['isRemoteEnabled' => true])
            ->setPaper('letter', 'portrait');

        try {
            return $pdf->download($nombreArchivo);
        } catch (\Throwable $e) {
            Log::error('Error al generar el acuse en PDF', [
                'acuse_id'   => $id,
                'usuario_id' => $usuario->id,
                'error'      => $e->getMessage(),
            ]);

            return redirect()->route('enlace.listadosancionados')
                ->with('errorM', 'No se pudo generar el acuse en PDF. Intente nuevamente; si el problema persiste, contacte al administrador.');
        }
    }

    private function obtenerSancionado($tipo, $id)
    {
        $usuario = auth()->user();
        $institucionId = $usuario->institucion_id;
        $tipoAcuse = $this->tipoAcusePermitido($usuario);

        if ($tipo === 'servidor_publico') {
            $model = ServidoresPublico::with(['acuse.institucion', 'sanciones'])
                ->where('institucion_id', $institucionId)
                ->where('tipo_falta', $tipoAcuse)
                ->findOrFail($id);

            return $this->mapearSancionado($model, 'servidor_publico', 'SERVIDOR PÚBLICO');
        }

        if ($tipo === 'persona_fisica') {
            $model = PersonasFisica::with(['acuse.institucion', 'sanciones'])
                ->where('institucion_id', $institucionId)
                ->whereHas('acuse', function ($query) use ($tipoAcuse) {
                    $query->where('tipo_acuse', $tipoAcuse);
                })
                ->findOrFail($id);

            return $this->mapearSancionado($model, 'persona_fisica', 'PERSONA FÍSICA');
        }

        $model = PersonasMoral::with(['acuse.institucion', 'sanciones'])
            ->where('institucion_id', $institucionId)
            ->whereHas('acuse', function ($query) use ($tipoAcuse) {
                $query->where('tipo_acuse', $tipoAcuse);
            })
            ->findOrFail($id);

        return $this->mapearSancionado($model, 'persona_moral', 'PERSONA MORAL');
    }

    private function mapearSancionado($model, string $tipoSujeto, string $tipoLabel, ?Acuse $acuse = null): object
    {
        $esMoral = $tipoSujeto === 'persona_moral';

        $nombre = $esMoral
            ? ($model->nombre_razon_social ?? '')
            : trim(($model->nombre ?? '').' '.($model->primer_apellido ?? '').' '.($model->segundo_apellido ?? ''));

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
            $model->inhabilitacion_anios ? $model->inhabilitacion_anios.' año(s)' : null,
            $model->inhabilitacion_meses ? $model->inhabilitacion_meses.' mes(es)' : null,
            $model->inhabilitacion_dias ? $model->inhabilitacion_dias.' día(s)' : null,
        ]);

        $inhabilitacion = ! empty($partesInhabilitacion)
            ? implode(', ', $partesInhabilitacion)
            : 'No aplica';

        if ($model->inhabilitacion_inicio || $model->inhabilitacion_final) {
            $inhabilitacion .= ' ('.$this->formatearFecha($model->inhabilitacion_inicio)
                .' al '.$this->formatearFecha($model->inhabilitacion_final).')';
        }

        $representante = 'N/A';
        if ($esMoral) {
            $representante = trim(implode(' ', array_filter([
                $model->nombre_representante ?? null,
                $model->primer_apellido_representante ?? null,
                $model->segundo_apellido_representante ?? null,
            ])));
            $representante = $representante !== '' ? mb_strtoupper($representante) : 'N/A';
        }

        return (object) [
            'expediente' => $model->expediente ?? 'S/N',
            'tipo_label' => $tipoLabel,
            'tipo_sujeto' => $tipoSujeto,
            'nombre_completo' => $nombre !== '' ? mb_strtoupper($nombre) : 'N/A',
            'identificador_fiscal' => $esMoral
                ? ($model->rfc_razon_social ?? 'N/A')
                : ($model->rfc ?? 'N/A'),
            'curp_datos' => $esMoral ? 'N/A' : ($model->curp ?? 'N/A'),
            'ente_publico' => $acuse?->institucion?->nombre ?? $model->acuse?->institucion?->nombre ?? 'N/A',
            'puesto' => $model->puesto_cargo ?? $model->puesto ?? 'No aplica / Contratista',
            'sexo' => $model->sexo ?? 'N/A',
            'tipo_sancion' => $tipoSancion ?: 'SANCIONADO',
            'falta' => $model->falta_cometida ?? 'N/A',
            'articulo_txt' => $sustento !== '' ? $sustento : 'N/A',
            'f_resolucion' => $this->formatearFecha($model->fecha_resolucion),
            'f_notificacion' => $this->formatearFecha($model->fecha_notificacion),
            'f_firme' => $this->formatearFecha($model->fecha_resolucion_firme),
            'f_notificacion_firme' => $this->formatearFecha($model->fecha_notificacion_firme),
            'inhabilitacion' => $inhabilitacion,
            'representante' => $representante,
            'curp_representante' => $esMoral ? ($model->curp_representante ?? 'N/A') : 'N/A',
            'rfc_representante' => $esMoral ? ($model->rfc_repesentante ?? 'N/A') : 'N/A',
            'objeto_social' => $esMoral ? ($model->objeto_social ?? 'N/A') : 'N/A',
            'referencia_s3' => $model->id_referencia_s3 ?? $model->acuse?->validacion_acuse ?? 'N/A',
        ];
    }

    /**
     * 1 = Faltas graves (ámbito de faltas graves + subtipo FG) | 2 = Faltas no graves
     */
    private function tipoAcusePermitido($usuario): int
    {
        $ambito  = (int) ($usuario->institucion?->ambito_competencia ?? 0);
        $subtipo = (int) ($usuario->subtipo ?? 2);

        return ($ambito === 1 && $subtipo === 1) ? 1 : 2;
    }

    /**
     * Tipos de acuse que el usuario puede consultar y descargar.
     *
     * Los entes con ámbito de competencia resuelven faltas graves (1) y no graves (2),
     * por lo que sus enlaces deben poder descargar los acuses de ambos tipos.
     */
    private function tiposAcusePermitidos($usuario): array
    {
        $ambito  = (int) ($usuario->institucion?->ambito_competencia ?? 0);
        $subtipo = (int) ($usuario->subtipo ?? 2);

        return $ambito === 1 ? [1, 2] : [($subtipo === 1 ? 1 : 2)];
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

    private function formatearFechaHora($fecha): string
    {
        if (empty($fecha)) {
            return 'N/A';
        }

        try {
            return Carbon::parse($fecha)->format('d/m/Y H:i:s');
        } catch (\Exception $e) {
            return (string) $fecha;
        }
    }
}
