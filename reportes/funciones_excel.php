<?php
function escaparTextoExcel(string $valor): string
{
    return htmlspecialchars($valor, ENT_XML1 | ENT_QUOTES, "UTF-8");
}

function celdaTextoExcel(string $referencia, string $valor, int $estilo): string
{
    return '<c r="' . $referencia . '" s="' . $estilo . '" t="inlineStr"><is><t xml:space="preserve">'
        . escaparTextoExcel($valor)
        . '</t></is></c>';
}

function celdaMontoExcel(string $referencia, string $valor, int $estilo): string
{
    if (preg_match('/^-?\d+(?:\.\d+)?$/D', $valor) !== 1) {
        return celdaTextoExcel($referencia, $valor, $estilo);
    }

    return '<c r="' . $referencia . '" s="' . $estilo . '" t="n"><v>' . $valor . '</v></c>';
}

function fechaSerialExcel(string $fecha): ?int
{
    $zonaHoraria = new DateTimeZone("UTC");
    $fechaValida = DateTimeImmutable::createFromFormat("!Y-m-d", $fecha, $zonaHoraria);
    $errores = DateTimeImmutable::getLastErrors();
    if (
        $fechaValida === false
        || ($errores !== false && ($errores["warning_count"] > 0 || $errores["error_count"] > 0))
    ) {
        return null;
    }

    $inicioExcel = new DateTimeImmutable("1899-12-30", $zonaHoraria);
    $serial = (int) $inicioExcel->diff($fechaValida)->format("%r%a");

    return $serial > 0 ? $serial : null;
}

function crearArchivoExcelFinanzas(string $tipo, array $rango, array $registros): string
{
    if (!class_exists(ZipArchive::class)) {
        throw new RuntimeException("La extensión ZIP de PHP no está disponible.");
    }

    $tipos = [
        "todos" => "Todos los movimientos",
        "ingresos" => "Ingresos",
        "gastos" => "Gastos",
        "ahorros" => "Ahorros",
        "aportes" => "Aportes a metas",
        "metas" => "Metas"
    ];
    if (!isset($tipos[$tipo])) {
        throw new InvalidArgumentException("El tipo de reporte no es válido.");
    }

    $desde = $rango["desde"] ?? null;
    $hasta = $rango["hasta"] ?? null;
    if ($desde === null && $hasta === null) {
        $periodo = "Periodo: todas las fechas";
    } else {
        $periodo = "Periodo: " . ($desde ?? "inicio") . " - " . ($hasta ?? "actualidad");
    }

    $filas = [];
    $filas[] = '<row r="1" ht="30" customHeight="1">'
        . celdaTextoExcel("A1", "FINNOVA | REPORTE DE " . strtoupper($tipos[$tipo]), 1)
        . '</row>';
    $filas[] = '<row r="2" ht="22" customHeight="1">'
        . celdaTextoExcel("A2", $periodo . " | Generado: " . date("d/m/Y H:i"), 2)
        . '</row>';
    $filas[] = '<row r="3"/>';

    $encabezados = ["Fecha", "Tipo", "Detalle", "Monto", "Estado"];
    $celdasEncabezado = [];
    foreach ($encabezados as $indice => $encabezado) {
        $referencia = chr(65 + $indice) . "4";
        $celdasEncabezado[] = celdaTextoExcel($referencia, $encabezado, 3);
    }
    $filas[] = '<row r="4" ht="24" customHeight="1">' . implode("", $celdasEncabezado) . '</row>';

    foreach ($registros as $indice => $fila) {
        $numeroFila = $indice + 5;
        $alternado = $indice % 2 === 1;
        $estiloFecha = $alternado ? 7 : 4;
        $estiloMonto = $alternado ? 8 : 5;
        $estiloTexto = $alternado ? 9 : 6;
        $fecha = (string) ($fila["fecha"] ?? "");
        $serialFecha = fechaSerialExcel($fecha);
        $celdaFecha = $serialFecha === null
            ? celdaTextoExcel("A" . $numeroFila, $fecha, $estiloTexto)
            : '<c r="A' . $numeroFila . '" s="' . $estiloFecha . '" t="n"><v>' . $serialFecha . '</v></c>';
        $celdas = [
            $celdaFecha,
            celdaTextoExcel("B" . $numeroFila, (string) ($fila["tipo"] ?? ""), $estiloTexto),
            celdaTextoExcel("C" . $numeroFila, (string) ($fila["detalle"] ?? ""), $estiloTexto),
            celdaMontoExcel("D" . $numeroFila, (string) ($fila["monto"] ?? ""), $estiloMonto),
            celdaTextoExcel("E" . $numeroFila, (string) ($fila["estado"] ?? ""), $estiloTexto)
        ];
        $filas[] = '<row r="' . $numeroFila . '">' . implode("", $celdas) . '</row>';
    }

    $ultimaFila = 4 + count($registros);
    $hoja = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<dimension ref="A1:E' . $ultimaFila . '"/>'
        . '<sheetViews><sheetView workbookViewId="0">'
        . '<pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/>'
        . '<selection pane="bottomLeft" activeCell="A5" sqref="A5"/>'
        . '</sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="19"/>'
        . '<cols>'
        . '<col min="1" max="1" width="14" customWidth="1"/>'
        . '<col min="2" max="2" width="20" customWidth="1"/>'
        . '<col min="3" max="3" width="54" customWidth="1"/>'
        . '<col min="4" max="4" width="18" customWidth="1"/>'
        . '<col min="5" max="5" width="22" customWidth="1"/>'
        . '</cols>'
        . '<sheetData>' . implode("", $filas) . '</sheetData>'
        . '<autoFilter ref="A4:E' . $ultimaFila . '"/>'
        . '<mergeCells count="2"><mergeCell ref="A1:E1"/><mergeCell ref="A2:E2"/></mergeCells>'
        . '<pageMargins left="0.3" right="0.3" top="0.5" bottom="0.5" header="0.2" footer="0.2"/>'
        . '</worksheet>';

    $estilos = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="2">'
        . '<numFmt numFmtId="164" formatCode="&quot;$&quot;#,##0.00;[Red]-&quot;$&quot;#,##0.00"/>'
        . '<numFmt numFmtId="165" formatCode="dd/mm/yyyy"/>'
        . '</numFmts>'
        . '<fonts count="3">'
        . '<font><sz val="10"/><color rgb="FF263445"/><name val="Arial"/><family val="2"/></font>'
        . '<font><b/><sz val="16"/><color rgb="FF097563"/><name val="Arial"/><family val="2"/></font>'
        . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Arial"/><family val="2"/></font>'
        . '</fonts>'
        . '<fills count="4">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF097563"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFF2F6FC"/><bgColor indexed="64"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="2">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border><left/><right/><top/><bottom style="thin"><color rgb="FFDCE5F0"/></bottom><diagonal/></border>'
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="10">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyFont="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"><alignment horizontal="right" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"><alignment vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="165" fontId="0" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="164" fontId="0" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1"><alignment horizontal="right" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1"><alignment vertical="center" wrapText="1"/></xf>'
        . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '<dxfs count="0"/>'
        . '<tableStyles count="0" defaultTableStyle="TableStyleMedium2" defaultPivotStyle="PivotStyleLight16"/>'
        . '</styleSheet>';

    $partes = [
        "[Content_Types].xml" => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>',
        "_rels/.rels" => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>',
        "xl/workbook.xml" => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<bookViews><workbookView/></bookViews>'
            . '<sheets><sheet name="Reporte Finnova" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>',
        "xl/_rels/workbook.xml.rels" => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>',
        "xl/styles.xml" => $estilos,
        "xl/worksheets/sheet1.xml" => $hoja
    ];

    $archivo = tempnam(sys_get_temp_dir(), "finnova_excel_");
    if ($archivo === false) {
        throw new RuntimeException("No fue posible preparar el archivo Excel.");
    }

    $zip = new ZipArchive();
    if ($zip->open($archivo, ZipArchive::OVERWRITE) !== true) {
        if (!unlink($archivo)) {
            error_log("No fue posible borrar el archivo temporal de Excel.");
        }
        throw new RuntimeException("No fue posible crear el archivo Excel.");
    }

    foreach ($partes as $nombre => $contenido) {
        if (!$zip->addFromString($nombre, $contenido)) {
            $zip->close();
            if (!unlink($archivo)) {
                error_log("No fue posible borrar el archivo temporal de Excel.");
            }
            throw new RuntimeException("No fue posible escribir el archivo Excel.");
        }
    }

    if (!$zip->close()) {
        if (!unlink($archivo)) {
            error_log("No fue posible borrar el archivo temporal de Excel.");
        }
        throw new RuntimeException("No fue posible finalizar el archivo Excel.");
    }

    return $archivo;
}
