<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $nombreArchivo ?? ('Acuse_Informe_Quincenal_' . $acuse->id) }}</title>
    <style>
        @page {
            size: letter;
            margin: 1.2cm;
        }
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            color: #222;
            font-size: 9pt;
            line-height: 1.4;
            margin: 0;
            padding: 0;
            background-color: {{ empty($usandoDompdf) ? '#e2e8f0' : '#fff' }};
        }
        .page-wrapper {
            background: #fff;
            @if(empty($usandoDompdf))
            max-width: 19cm;
            margin: 20px auto;
            padding: 1.2cm;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            @endif
        }
        .toolbar-no-print {
            background: #1a365d;
            color: #fff;
            padding: 10px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
        }
        .toolbar-no-print button {
            background: #2563eb;
            color: #fff;
            border: none;
            padding: 6px 14px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 9pt;
            font-weight: bold;
            margin-left: 8px;
        }
        .toolbar-no-print button.secondary {
            background: #475569;
        }
        @media print {
            body {
                background-color: #fff !important;
            }
            .toolbar-no-print {
                display: none !important;
            }
            .page-wrapper {
                margin: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
                max-width: 100% !important;
            }
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2px solid #1a365d;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .header-logo {
            font-size: 14pt;
            font-weight: bold;
            color: #1a365d;
        }
        .header-title {
            text-align: right;
            font-size: 8pt;
            color: #555;
        }
        .doc-title {
            text-align: center;
            background-color: #f4f4f4;
            padding: 6px;
            border: 1px solid #ccc;
            margin-bottom: 12px;
            font-weight: bold;
            font-size: 10pt;
            color: #1a365d;
            text-transform: uppercase;
        }
        .fundamento-box {
            border: 1px solid #1a365d;
            background-color: #f8fafc;
            padding: 8px;
            font-size: 8pt;
            text-align: justify;
            margin-bottom: 15px;
            line-height: 1.3;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
        }
        .data-table th, .data-table td {
            border: 1px solid #ccc;
            padding: 5px 8px;
            font-size: 8.5pt;
        }
        .data-table th {
            background-color: #f0f0f0;
            text-align: left;
            width: 30%;
        }
        .data-table th.label-cell {
            background-color: #f8fafc;
            text-align: left;
            width: 35%;
            color: #334155;
            font-weight: bold;
        }
        .data-table th.section-header {
            background-color: #1a365d;
            color: #ffffff !important;
            text-align: left;
            font-weight: bold;
            font-size: 9pt;
            letter-spacing: 0.4px;
            padding: 6px 9px;
        }
        .footer-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        .footer-table td {
            vertical-align: middle;
        }
        .cadena-box {
            font-family: monospace;
            font-size: 7pt;
            word-break: break-all;
            background: #f1f5f9;
            padding: 6px;
            border: 1px dashed #cbd5e1;
        }
        .detalle-sancionado {
            page-break-before: always;
        }
    </style>
</head>
<body>

    @php
        $tipoAcuseTexto = $tipoAcuseTexto ?? ($acuse->tipo_acuse == 1 ? 'Faltas Graves' : 'Faltas No Graves');
        $esExtemporaneo = $esExtemporaneo ?? false;
        $fechaRecepcion = $fechaRecepcion ?? ($acuse->created_at ? $acuse->created_at->format('d/m/Y H:i:s') : 'N/A');
        $detalles = $detalles ?? collect();
        $folioAcuse = $acuse->validacion_acuse ?? ('ACUSE-S3-' . $acuse->id);
    @endphp

    @if(empty($usandoDompdf))
    <div class="toolbar-no-print">
        <div>
            <strong>Acuse de Informe Quincenal ({{ $tipoAcuseTexto }})</strong>
        </div>
        <div>
            <button type="button" onclick="exportarDocumentoPdf()">Descargar PDF</button>
            <button type="button" class="secondary" onclick="window.print()">Imprimir</button>
        </div>
    </div>
    @endif

    <div class="page-wrapper" id="acuse-pdf-content">
        <table class="header-table">
            <tr>
                <td class="header-logo">S E S A E Q R O O</td>
                <td class="header-title">
                    <strong>SECRETARÍA EJECUTIVA DEL SISTEMA ANTICORRUPCIÓN DEL ESTADO DE QUINTANA ROO</strong><br>
                    SISTEMA LOCAL DE INFORMACIÓN DE SANCIONADOS (S3)
                </td>
            </tr>
        </table>

        <div class="doc-title">
            ACUSE DE RECIBIDO
        </div>

        <div class="fundamento-box">
            Con fundamento en los artículos 48 párrafo segundo, 49 fracción III, 50, 52 y 53 de la Ley General del Sistema Nacional Anticorrupción, 27 párrafo cuarto de la Ley General de Responsabilidades Administrativas, 41 de la Ley del Sistema Anticorrupción del Estado de Quintana Roo, 40 fracción II de los Estatutos de la Secretaría Ejecutiva del Sistema Anticorrupción del Estado de Quintana Roo, 6, 7 y 10 de las Bases para el Funcionamiento del Sistema Local de Información del Sistema Anticorrupción del Estado de Quintana, se hace constar la recepción de la información adjunta en esta plataforma, correspondiente al informe quincenal de sanciones emitidas en el periodo indicado.
            <br><br>
            <strong>Dirección de Servicios Tecnológicos y Plataforma Digital de la SESAEQROO</strong>
        </div>

        <table class="data-table">
            <tr>
                <th>Ente público responsable:</th>
                <td><strong>{{ $acuse->institucion->nombre ?? 'N/A' }}</strong></td>
            </tr>
            <tr>
                <th>Clasificación del acuse:</th>
                <td>
                    <strong>
                        @if($acuse->tipo_acuse == 1)
                            <span style="color: #b91c1c;">FALTAS GRAVES</span>
                        @elseif($acuse->tipo_acuse == 2)
                            <span style="color: #1d4ed8;">FALTAS NO GRAVES</span>
                        @else
                            {{ $tipoAcuseTexto }}
                        @endif
                    </strong>
                </td>
            </tr>
            <tr>
                <th>Periodo correspondiente:</th>
                <td>{{ $acuse->periodo->descripcion ?? 'N/A' }}</td>
            </tr>
            <tr>
                <th>Condición del envío:</th>
                <td>
                    <strong>
                        @if($esExtemporaneo)
                            <span style="color: #b45309;">EXTEMPORÁNEO</span>
                        @else
                            <span style="color: #15803d;">NORMAL</span>
                        @endif
                    </strong>
                </td>
            </tr>
            <tr>
                <th>Fecha límite de entrega:</th>
                <td>{{ $acuse->periodo && $acuse->periodo->fecha_reporte_final ? \Carbon\Carbon::parse($acuse->periodo->fecha_reporte_final)->format('d/m/Y') : 'N/A' }}</td>
            </tr>
            <tr>
                <th>Total de registros integrados:</th>
                <td><strong>{{ $acuse->total_registros ?? 0 }}</strong></td>
            </tr>
            <tr>
                <th colspan="2" class="section-header">Desglose de registros</th>
            </tr>
            <tr>
                <th class="label-cell">Servidores públicos - faltas no graves:</th>
                <td>{{ $acuse->total_sp_no_graves ?? 0 }}</td>
            </tr>
            <tr>
                <th class="label-cell">Servidores públicos - faltas graves:</th>
                <td>{{ $acuse->total_sp_graves ?? 0 }}</td>
            </tr>
            <tr>
                <th class="label-cell">Personas físicas - faltas graves:</th>
                <td>{{ $acuse->total_pf_graves ?? 0 }}</td>
            </tr>
            <tr>
                <th class="label-cell">Personas morales - faltas graves:</th>
                <td>{{ $acuse->total_pm_graves ?? 0 }}</td>
            </tr>
            <tr>
                <th>Folio de validación:</th>
                <td><code>{{ $folioAcuse }}</code></td>
            </tr>
            <tr>
                <th>Fecha y hora de registro:</th>
                <td>{{ $fechaRecepcion }}</td>
            </tr>
        </table>

        @php
            $cadenaQr = $folioAcuse;
        @endphp

        <table class="footer-table">
            <tr>
                <td style="width: 75%; padding-right: 15px;">
                    <strong>Sello digital de verificación:</strong>
                    <div class="cadena-box">
                        ||S3|SESAEQROO|{{ $acuse->institucion_id }}|{{ $cadenaQr }}|TIPO:{{ $tipoAcuseTexto }}|{{ $acuse->created_at }}||
                    </div>
                </td>
                <td style="width: 25%; text-align: center; vertical-align: middle;">
                    @php
                        $textoQr = "||S3|SESAEQROO|" . ($acuse->institucion_id ?? '') . "|" . ($acuse->validacion_acuse ?? '') . "|" . $tipoAcuseTexto . "|" . ($acuse->fecha_reporte_acuse ?? $acuse->created_at) . "||";
                        $qrUrl = "https://quickchart.io/qr?text=" . urlencode($textoQr) . "&size=100";
                    @endphp

                    <img src="{{ $qrUrl }}" width="100" height="100" crossorigin="anonymous" alt="Código QR">
                </td>
            </tr>
        </table>

        @foreach($detalles as $detalle)
        <div class="detalle-sancionado">
            <table class="header-table">
                <tr>
                    <td class="header-logo">S E S A E Q R O O</td>
                    <td class="header-title">
                        <strong>SECRETARÍA EJECUTIVA DEL SISTEMA ANTICORRUPCIÓN DEL ESTADO DE QUINTANA ROO</strong><br>
                        SISTEMA LOCAL DE INFORMACIÓN DE SANCIONADOS (S3)
                    </td>
                </tr>
            </table>

            <div class="doc-title">
                DETALLE DEL REGISTRO: {{ $detalle->expediente }} ({{ $detalle->tipo_label }})
            </div>

            <table class="data-table">
                <tr>
                    <th colspan="2" class="section-header">Identificación del sancionado</th>
                </tr>
                <tr>
                    <th class="label-cell">Nombre o razón social:</th>
                    <td><strong>{{ $detalle->nombre_completo }}</strong></td>
                </tr>
                <tr>
                    <th class="label-cell">RFC (identificador fiscal):</th>
                    <td>{{ $detalle->identificador_fiscal }}</td>
                </tr>
                @if($detalle->tipo_sujeto !== 'persona_moral')
                <tr>
                    <th class="label-cell">CURP:</th>
                    <td>{{ $detalle->curp_datos }}</td>
                </tr>
                @endif
                @if($detalle->tipo_sujeto === 'servidor_publico')
                <tr>
                    <th class="label-cell">Sexo:</th>
                    <td>{{ $detalle->sexo }}</td>
                </tr>
                @endif

                <tr>
                    <th colspan="2" class="section-header">Origen y adscripción</th>
                </tr>
                <tr>
                    <th class="label-cell">Dependencia u organismo (ente):</th>
                    <td>{{ $detalle->ente_publico }}</td>
                </tr>
                <tr>
                    <th class="label-cell">Puesto, cargo o comisión:</th>
                    <td>{{ $detalle->puesto }}</td>
                </tr>

                <tr>
                    <th colspan="2" class="section-header">Detalles de la sanción</th>
                </tr>
                <tr>
                    <th class="label-cell">Tipo de medida correctiva:</th>
                    <td><strong style="color: #c53030;">{{ $detalle->tipo_sancion }}</strong></td>
                </tr>
                <tr>
                    <th class="label-cell">Falta o conducta cometida:</th>
                    <td>{{ $detalle->falta }}</td>
                </tr>
                <tr>
                    <th class="label-cell">Sustento jurídico:</th>
                    <td>{{ $detalle->articulo_txt }}</td>
                </tr>
                <tr>
                    <th class="label-cell">Inhabilitación:</th>
                    <td>{{ $detalle->inhabilitacion }}</td>
                </tr>

                @if($detalle->tipo_sujeto === 'persona_moral')
                <tr>
                    <th colspan="2" class="section-header">Representante legal</th>
                </tr>
                <tr>
                    <th class="label-cell">Nombre del representante:</th>
                    <td>{{ $detalle->representante }}</td>
                </tr>
                <tr>
                    <th class="label-cell">CURP del representante:</th>
                    <td>{{ $detalle->curp_representante }}</td>
                </tr>
                <tr>
                    <th class="label-cell">RFC del representante:</th>
                    <td>{{ $detalle->rfc_representante }}</td>
                </tr>
                <tr>
                    <th class="label-cell">Objeto social:</th>
                    <td>{{ $detalle->objeto_social }}</td>
                </tr>
                @endif

                <tr>
                    <th colspan="2" class="section-header">Cronología procesal</th>
                </tr>
                <tr>
                    <th class="label-cell">Fecha de resolución:</th>
                    <td>{{ $detalle->f_resolucion }}</td>
                </tr>
                <tr>
                    <th class="label-cell">Fecha de notificación:</th>
                    <td>{{ $detalle->f_notificacion }}</td>
                </tr>
                <tr>
                    <th class="label-cell">Resolución firme:</th>
                    <td>{{ $detalle->f_firme }}</td>
                </tr>
                <tr>
                    <th class="label-cell">Notificación firme:</th>
                    <td>{{ $detalle->f_notificacion_firme }}</td>
                </tr>
                <tr>
                    <th class="label-cell">Sello / folio único S3:</th>
                    <td><code>{{ $detalle->referencia_s3 }}</code></td>
                </tr>
            </table>

            <table class="footer-table">
                <tr>
                    <td style="width: 70%; padding-right: 15px;">
                        <strong>Folio del acuse:</strong>
                        <div class="cadena-box">{{ $folioAcuse }}</div>
                    </td>
                    <td style="width: 30%; text-align: right; vertical-align: middle; font-size: 7.5pt; color: #555;">
                        Documento generado como anexo del acuse de informe quincenal.
                    </td>
                </tr>
            </table>
        </div>
        @endforeach
    </div>

    @if(empty($usandoDompdf))
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script>
        function exportarDocumentoPdf() {
            const elemento = document.getElementById('acuse-pdf-content');
            const nombrePdf = @json($nombreArchivo ?? ('Acuse_Informe_Quincenal_' . $acuse->id . '.pdf'));

            if (typeof html2pdf !== 'undefined') {
                const opciones = {
                    margin:       [12, 12, 12, 12],
                    filename:     nombrePdf,
                    image:        { type: 'jpeg', quality: 0.98 },
                    html2canvas:  { scale: 2, useCORS: true, logging: false },
                    jsPDF:        { unit: 'mm', format: 'letter', orientation: 'portrait' }
                };
                html2pdf().set(opciones).from(elemento).save();
            } else {
                window.print();
            }
        }

        window.addEventListener('load', function () {
            exportarDocumentoPdf();
        });
    </script>
    @endif

</body>
</html>
