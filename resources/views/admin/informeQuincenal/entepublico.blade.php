@extends('layouts.master')

@section('content')

<!-- INICIO Mensaje sweetalert2, cuando el controlador retorna a la vista por validación de datos -->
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
<!-- FIN Mensaje sweetalert2, cuando el controlador retorna a la vista por validación de datos -->

{{-- Título de página --}}
<div class="page-title p-4">
    <div class="row">
        <div class="col-12 col-md-8 order-md-1 order-last">
            <h3>Informe quincenal</h3>
            <p class="text-subtitle text-muted">
                El presente apartado visualiza la información del estatus de cumplimiento de un ente público proveedor de información en un periodo específico.
            </p>
        </div>
        <div class="col-12 col-md-4 order-md-2 order-first">
            <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="#">Informe quincenal</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Entes públicos</li>
                </ol>
            </nav>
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
                        <form method="POST" name="formulario" id="formulario" action="{{ route('informe-ente.buscar') }}">
                            @csrf
                            <div class="row g-3 align-items-end">
                                <div class="col-12 col-md-6">
                                    <h6><span class="text-danger">*</span>Especificar un ejercicio</h6>
                                    <select class="form-select text-body fw-bold" name="anio" id="filtroAnio" required>
                                        <option value="" disabled selected>Ejercicio</option>
                                        @foreach($anios as $anio)
                                            <option value="{{ $anio }}">{{ $anio }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12 col-md-6">
                                    <h6>Especificar mes</h6>
                                    <select class="form-select text-body fw-bold" name="mes" id="filtroMes">
                                        <option value="" selected>Todos los meses</option>
                                        @foreach($meses as $key => $mes)
                                            <option value="{{ $key }}">{{ $mes }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12">
                                    <h6><span class="text-danger">*</span>Especificar ente público proveedor de información</h6>
                                    <select class="choices form-select text-body fw-bold" name="proveedor" id="filtroProveedor">
                                        <option value="" disabled selected hidden>Ente público</option>
                                        @foreach($proveedores as $prov)
                                            <option value="{{ $prov->id }}">{{ $prov->nombre }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12">
                                    <div class="d-flex flex-wrap justify-content-center align-items-center gap-2">
                                        <button id="btnGenerar" type="submit" class="btn btn-primary btn-sm">
                                            <i class="bi bi-check-circle-fill me-2"></i>Consultar informe quincenal
                                        </button>
                                        <a id="btnLimpiar" href="{{ route('informe-ente') }}" class="btn btn-outline-secondary btn-sm">
                                            <i class="bi bi-eraser me-2"></i>Restablecer criterios de búsqueda
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </section>

    @isset($institucion)
    {{-- TÍTULO DEL ENTE PÚBLICO BUSCADO --}}
    <section class="section">
        <div class="row mt-4">
            <div class="col-12">
                <div class="card shadow-sm border-start border-primary border-4">
                    <div class="card-body text-center py-3">
                        <h4 class="fw-bold text-primary mb-0">{{ $institucion->nombre }}</h4>
                    </div>
                </div>
            </div>
        </div>
    </section>
    @endisset

    {{-- CARDS DINÁMICAS --}}
    <section class="section">
        <div class="row mt-4">
            @foreach($cards as $card)
            <div class="col-12 col-md-4 mb-4">
                <div class="card shadow-sm h-100 border-start border-{{ $card['color'] }} border-4">
                    <div class="card-body text-center">
                        <p class="card-text fw-bold text-body mb-2 small">{{ $card['label'] }}</p>
                        <h1 class="display-3 fw-bold text-{{ $card['color'] }}">{{ $card['valor'] }}</h1>
                    </div>
                </div>
            </div>
            @endforeach
        </div>
    </section>

    {{-- TABLA --}}
    <section class="section">
        <div class="card">
            <div class="card-header"><h5 class="card-title">Listado de informes quincenales reportados</h5></div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table" id="table1">
                        <thead class="bg-body-secondary text-body">
                            <tr>
                                <th>No.</th>
                                <th>Periodo del informe</th>
                                <th>Registros reportados</th>
                                <th>Fecha envío reporte</th>
                                <th>Estatus</th>
                                <th>Acción</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($informes as $index => $inf)
                            <tr class="fs-6">
                                <td align="center"><small>{{ $index + 1 }}</small></td>
                                <td align="center"><small>{{ $inf['periodo'] }}</small></td>
                                <td align="center"><small>{{ $inf['registros'] }}</small></td>
                                <td align="center"><small>{{ $inf['fecha'] }}</small></td>
                                <td align="center">
                                    <small>
                                        <span class="badge {{ $inf['estatus'] == 'Normal' ? 'text-bg-success' : 'text-bg-warning' }}">
                                            {{ $inf['estatus'] }}
                                        </span>
                                    </small>
                                </td>
                                <td align="center">
                                    <small>
                                        <a href="{{ route('informe-ente.acuse.pdf', ['id' => $inf['id']]) }}" target="_blank" class="btn btn-outline-primary btn-sm">
                                            <i class="bi bi-download"></i>&nbsp;Acuse
                                        </a>
                                    </small>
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

@push('styles')
<style>
    html[data-bs-theme="dark"] .choices__inner,
    html[data-bs-theme="dark"] .choices__list--dropdown,
    html[data-bs-theme="dark"] .choices__list[aria-expanded] {
        background-color: var(--bs-body-bg) !important;
        border-color: var(--bs-border-color) !important;
        color: var(--bs-body-color) !important;
    }

    html[data-bs-theme="dark"] .choices__input,
    html[data-bs-theme="dark"] .choices__input--cloned {
        background-color: var(--bs-body-bg) !important;
        border-color: var(--bs-border-color) !important;
        color: var(--bs-body-color) !important;
    }

    html[data-bs-theme="dark"] .choices__list--single .choices__item,
    html[data-bs-theme="dark"] .choices__list--dropdown .choices__item,
    html[data-bs-theme="dark"] .choices__list[aria-expanded] .choices__item {
        color: var(--bs-body-color) !important;
    }

    html[data-bs-theme="dark"] .choices__list--dropdown .choices__item--selectable.is-highlighted,
    html[data-bs-theme="dark"] .choices__list[aria-expanded] .choices__item--selectable.is-highlighted {
        background-color: var(--bs-tertiary-bg) !important;
        color: var(--bs-body-color) !important;
    }

    html[data-bs-theme="dark"] .choices[data-type*="select-one"]::after {
        border-color: var(--bs-body-color) transparent transparent !important;
    }

    html[data-bs-theme="dark"] .choices[data-type*="select-one"].is-open::after {
        border-color: transparent transparent var(--bs-body-color) !important;
    }
</style>
@endpush
