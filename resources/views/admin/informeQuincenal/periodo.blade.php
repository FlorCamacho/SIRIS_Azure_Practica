@extends('layouts.master')

@section('content')
{{-- INICIO Mensaje sweetalert2, cuando el controlador retorna advertencia de la validación de datos del request --}}
@if($errors->any())
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            Swal.fire({
                title: '¡Advertencia: error en la validación de datos!',
                icon: 'warning',
                theme: 'light', //"dark" modo oscuro, "light" modo normal
                html:
                    `<ul style="text-align: left; display: inline-block;">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>`,
                confirmButtonText: 'Aceptar'
            });
        });
    </script>
@endif
{{-- FIN Mensaje sweetalert2, cuando el controlador retorna advertencia de la validación de datos del request --}}

{{-- Realizo Arturo Rangel  --}}
<div class="page-title p-4">
    <div class="page-title">
        <div class="row">
            <div class="col-12 col-md-8 order-md-1 order-last">
                <h3>Informe quincenal</h3>
                <p class="text-subtitle text-muted">
                    El presente apartado permite visualizar el estatus de cumplimiento del registro de información de los entes públicos en un periodo determinado
                </p>
            </div>
            <div class="col-12 col-md-4 order-md-2 order-first">
                <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="#">Informe quincenal</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Periodo informado</li>
                    </ol>
                </nav>
            </div>
        </div>
    </div>
</div>

<div class="page-content px-4">

    {{-- FILTROS --}}
    <section class="basic-choices">
        <div class="row match-height">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h4 class="card-title">Criterios de búsqueda</h4>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('buscar-periodo-informado') }}" id="formBusqueda">
                            @csrf
                            <div class="row mb-4 justify-content-center">
                                <div class="col-md-4">
                                    <h6> <span class="text-danger">*</span>Especificar un ejercicio</h6>
                                    <select name="ejercicio" id="filtroAnio" class="form-select text-dark fw-bold">
                                        @foreach($ejercicios as $ejercicio)
                                            <option value="{{ $ejercicio }}" {{ $ejercicio == $ejercicioSeleccionado ? 'selected' : '' }}>
                                                {{ $ejercicio }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <h6> <span class="text-danger">*</span> Seleccionar un periodo informado</h6>
                                    <select name="periodo" id="filtroPeriodo" class="form-select">
                                        @foreach($periodos as $periodo)
                                            <option value="{{ $periodo->id }}" {{ $periodo->id == $periodoSeleccionado ? 'selected' : '' }}>
                                                {{ $periodo->descripcion }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="row mt-3 justify-content-center">
                                <div class="col-md-8 mb-4 text-center">
                                    <button id="btnGenerar" type="submit" class="btn btn-primary btn-sm me-2">
                                        <i class="bi bi-check-circle-fill me-2"></i>Generar informe quincenal
                                    </button>
                                    <a id="btnLimpiar" href="{{ route('periodo-informado') }}" class="btn btn-light btn-sm me-2">
                                        <i class="bi bi-eraser me-2"></i>Restablecer criterios de búsqueda
                                    </a>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- CARDS -->
    <div class="row justify-content-center">
        @foreach($stats as $index => $stat)
            <div class="col-12 col-md-4 mb-4">
                <div class="card shadow-sm h-100 border-start border-{{ $stat['color'] }} border-4">
                    <div class="card-body text-center d-flex flex-column justify-content-center">
                        <p class="card-text fw-bold text-dark mb-2 small">
                            {{ $stat['label'] }}
                        </p>
                        <h1 id="stat-val-{{ $index }}" class="display-3 fw-bold text-{{ $stat['color'] }}">
                            {{ $stat['value'] }}
                        </h1>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <!-- TABLA DATATABLE -->
    <section class="section">
        <div class="card">
            <div class="card-header">
               <div class="row">
                <div class="col-xl-6 col-lg-6 col-md-6 col-sm-12 align-self-start">
                    <h5 class="card-title">Listado de entes públicos proveedores de información</h5>
                </div>
               </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover" id="table1">
                        <thead class="bg-light">
                            <tr>
                                <th>No.</th>
                                <th>Ente público</th>
                                <th>Registros reportados</th>
                                <th>Fecha envió reporte</th>
                                <th>Estatus</th>
                                <th>Acción</th>
                            </tr>
                        </thead>
                        <tbody id="tablaEntes">
                            @php $c = 1; @endphp
                            @foreach($entes as $ente)
                                <tr class="fs-6">
                                    <td><small>{{ $c }}</small></td>
                                    <td><small>{{ $ente['nombre'] }}</small></td>
                                    <td><small>{{ $ente['registros'] }}</small></td>
                                    <td><small>{{ $ente['fecha'] }}</small></td>
                                    <td>
                                        <span class="badge bg-{{ $ente['color'] }}">
                                            <small>{{ $ente['estatus'] }}</small>
                                        </span>
                                    </td>
                                    <td>
                                        <button type="button" class="btn btn-outline-primary btn-sm btn-acuse d-inline-flex align-items-center gap-1"
                                                data-url="{{ route('descargar-acuse-periodo-informado', $ente['acuse_id']) }}"
                                                data-ente="{{ $ente['nombre'] }}">
                                            <i class="bi bi-file-earmark-pdf lh-1"></i><small class="lh-1">Acuse</small>
                                        </button>
                                    </td>
                                </tr>
                                @php $c++; @endphp
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>
</div>

{{-- MODAL: vista previa del acuse antes de descargar --}}
<div class="modal fade" id="modalAcuse" tabindex="-1" aria-labelledby="modalAcuseTitulo" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalAcuseTitulo">Vista previa del acuse</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-0">
                <iframe id="iframeAcuse" title="Vista previa del acuse" style="width:100%; height:75vh; border:0;"></iframe>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cerrar</button>
                <a id="btnDescargarAcuse" href="#" class="btn btn-primary btn-sm">
                    <i class="bi bi-download me-2"></i>Descargar PDF
                </a>
            </div>
        </div>
    </div>
</div>

<script>
    // Al cambiar el ejercicio se recargan los periodos (estatus=1) de ese ejercicio
    document.addEventListener('DOMContentLoaded', function () {
        const selectAnio = document.getElementById('filtroAnio');
        const selectPeriodo = document.getElementById('filtroPeriodo');
        const urlPeriodos = "{{ route('periodos-por-ejercicio-periodo-informado', ['ejercicio' => '__EJERCICIO__']) }}";

        if (!selectAnio || !selectPeriodo) return;

        selectAnio.addEventListener('change', function () {
            fetch(urlPeriodos.replace('__EJERCICIO__', encodeURIComponent(this.value)), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(function (r) { return r.json(); })
            .then(function (periodos) {
                selectPeriodo.innerHTML = '';
                periodos.forEach(function (p) {
                    const opt = document.createElement('option');
                    opt.value = p.id;
                    opt.textContent = p.descripcion;
                    selectPeriodo.appendChild(opt);
                });
            })
            .catch(function (e) { console.error('No se pudieron cargar los periodos:', e); });
        });

        // Al elegir otro periodo se envía la búsqueda (POST) automáticamente;
        // el botón "Generar informe quincenal" sigue funcionando.
        selectPeriodo.addEventListener('change', function () {
            document.getElementById('formBusqueda').requestSubmit();
        });
    });

    // Vista previa del acuse en un modal; desde ahí se descarga el PDF
    document.addEventListener('DOMContentLoaded', function () {
        const modalEl = document.getElementById('modalAcuse');
        const iframe = document.getElementById('iframeAcuse');
        const btnDescargar = document.getElementById('btnDescargarAcuse');

        document.addEventListener('click', function (e) {
            const boton = e.target.closest('.btn-acuse');
            if (!boton) return;

            const url = boton.dataset.url;
            document.getElementById('modalAcuseTitulo').textContent = 'Vista previa del acuse - ' + boton.dataset.ente;
            iframe.src = url;                         // vista previa (sin descargar)
            btnDescargar.href = url + '?descargar=1'; // descarga el archivo

            if (typeof bootstrap !== 'undefined') {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            } else {
                window.open(url, '_blank'); // respaldo si Bootstrap JS no está cargado
            }
        });

        // Al cerrar el modal se limpia el visor
        modalEl.addEventListener('hidden.bs.modal', function () { iframe.src = 'about:blank'; });
    });
</script>
@endsection