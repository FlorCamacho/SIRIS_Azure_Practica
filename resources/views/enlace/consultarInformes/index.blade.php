@extends('layouts.master')

@section('content')

<div class="page-title p-4">
    <div class="row">
        <div class="col-12 col-md-8 order-md-1 order-last">
            <h3>Consultar informes</h3>
            <p class="text-subtitle text-muted">
                El presente apartado muestra el historial de reportes quincenales reportados por el ente público proveedor de información.
            </p>
        </div>
        <div class="col-12 col-md-4 order-md-2 order-first">
            <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a>Consultar informes</a></li>
                </ol>
            </nav>
        </div>
    </div>
</div>

<br>

<div class="page-content px-4">

    {{-- FILTROS --}}
    <section class="basic-choices">
        <div class="card">
            <div class="card-body">
                <h5 class="card-title mb-4">Criterios de búsqueda</h5>

                {{-- Usamos url()->current() para evitar el error de RouteNotFound --}}
                <form method="GET" action="{{ url()->current() }}">
                    <div class="row mb-3">
                        <div class="col-md-4">
                            <h6>Especificar ejercicio</h6>
                            <select name="ejercicio" class="form-select text-dark fw-bold">
                                @foreach($ejercicios_disponibles as $anio)
                                    <option value="{{ $anio }}" {{ $ejercicio_filtro == $anio ? 'selected' : '' }}>
                                        {{ $anio }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <h6>Especificar periodo</h6>
                            <select name="periodo" class="form-select text-dark fw-bold">
                                <option value="">Todos</option>
                                @foreach($meses_disponibles as $mes)
                                    <option value="{{ $mes }}" {{ request('periodo') == $mes ? 'selected' : '' }}>
                                        {{ ucfirst(mb_strtolower($mes, 'UTF-8')) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <h6>Tipo de acuse emitido</h6>
                            <select name="tipo_acuse" class="form-select text-dark fw-bold">
                                @if(!empty($ambito_competencia))
                                    <option value="">Todos</option>
                                @endif
                                @foreach(($tipos_acuse_disponibles ?? [1 => 'Faltas graves', 2 => 'Faltas no graves']) as $valorTipo => $textoTipo)
                                    <option value="{{ $valorTipo }}" {{ (string) request('tipo_acuse') === (string) $valorTipo ? 'selected' : '' }}>
                                        {{ $textoTipo }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-12 text-end">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-search"></i> Buscar
                            </button>
                            <a href="{{ url()->current() }}" class="btn btn-secondary">
                                <i class="bi bi-arrow-counterclockwise"></i> Limpiar
                            </a>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </section>

    <br>

    {{-- TABLA DE RESULTADOS --}}
    <section class="section">
        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table" id="table1">
                        <thead class="bg-light">
                            <tr>
                                <th>No. reporte</th>
                                <th>Ente público</th>
                                <th>Tipo de acuse</th>
                                <th>Periodo informe quincenal</th>
                                <th>Fecha de envío</th>
                                <th>Estatus</th>
                                <th>Acción</th>
                            </tr>
                        </thead>
                        {{-- DataTables manejará el estado vacío automáticamente, quitamos el @empty --}}
                        <tbody>
                            @foreach($informes as $informe)
                            @php
                                $numeroReportePeriodo = ($informe->periodo && $informe->periodo->mes && $informe->periodo->quincena)
                                    ? (((int) $informe->periodo->mes - 1) * 2 + (int) $informe->periodo->quincena)
                                    : ($informe->periodo_id ?? $loop->iteration);
                            @endphp
                            <tr class="fs-6">
                                <td align="center" data-order="{{ $numeroReportePeriodo }}">
                                    <small>{{ $numeroReportePeriodo }}</small>
                                </td>
                                
                                <td align="justify">
                                    <small>{{ ucfirst(mb_strtolower($informe->institucion->nombre ?? 'n/a', 'UTF-8')) }}</small>
                                </td>

                                <td align="center">
                                    @if($informe->tipo_acuse == 1)
                                        <span class="badge bg-danger">
                                            <small>Faltas graves</small>
                                        </span>
                                    @elseif($informe->tipo_acuse == 2)
                                        <span class="badge bg-primary">
                                            <small>Faltas no graves</small>
                                        </span>
                                    @else
                                        <span class="badge bg-secondary">
                                            <small>N/a</small>
                                        </span>
                                    @endif
                                </td>

                                <td align="justify">
                                    <small>{{ ucfirst(mb_strtolower($informe->periodo->descripcion ?? 'sin periodo', 'UTF-8')) }}</small>
                                </td>
                                
                                <td align="center">
                                    @php
                                        $fechaEnvioObj = \Carbon\Carbon::parse($informe->created_at ?? $informe->fecha_reporte_acuse)->locale('es');
                                        $mesEnvioTexto = mb_strtolower($fechaEnvioObj->translatedFormat('F'), 'UTF-8');
                                    @endphp
                                    <small>{{ $fechaEnvioObj->format('j') }} de {{ $mesEnvioTexto }} del {{ $fechaEnvioObj->format('Y') }}</small>
                                </td>
                                
                                <td align="center">
                                    @php
                                        $esExtemporaneo = false;
                                        if ((int) $informe->estado_reporte_acuse === 2) {
                                            $esExtemporaneo = true;
                                        } elseif ($informe->periodo && ($informe->periodo->fecha_reporte_final || $informe->periodo->fecha_final)) {
                                            $fLimite = \Carbon\Carbon::parse($informe->periodo->fecha_reporte_final ?? $informe->periodo->fecha_final)->endOfDay();
                                            $fEnvio = $informe->created_at ? \Carbon\Carbon::parse($informe->created_at) : null;
                                            $fReporte = $informe->fecha_reporte_acuse ? \Carbon\Carbon::parse($informe->fecha_reporte_acuse)->endOfDay() : null;

                                            if (($fEnvio && $fEnvio->greaterThan($fLimite)) || ($fReporte && $fReporte->greaterThan($fLimite))) {
                                                $esExtemporaneo = true;
                                            }
                                        }
                                    @endphp

                                    @if($esExtemporaneo)
                                        <span class="badge bg-warning text-dark">
                                            <small>Extemporáneo</small>
                                        </span>
                                    @else
                                        <span class="badge bg-success">
                                            <small>Normal</small>
                                        </span>
                                    @endif
                                </td>
                                
                                <td align="center">
                                    <a href="{{ route('enlace.consultar_informe.pdf', $informe->id) }}" target="_blank" class="btn btn-outline-primary btn-sm">
                                        <small><i class="bi bi-download"></i> Acuse</small>
                                    </a>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

</div>

@endsection
