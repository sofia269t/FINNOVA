<?php
function obtenerResumenPresupuestoMensual(mysqli $conexion, int $usuarioId): array
{
    $fechaMes = new DateTimeImmutable("first day of this month");
    $inicioMes = $fechaMes->format("Y-m-d");
    $inicioMesSiguiente = $fechaMes->modify("first day of next month")->format("Y-m-d");
    $sql = "SELECT
                COALESCE((SELECT SUM(i.ingMonto) FROM ingreso i
                          WHERE i.ingUsuario = ? AND i.ingFecha >= ? AND i.ingFecha < ?), 0) AS total_ingresos,
                COALESCE((SELECT SUM(g.gasMonto) FROM gastos g
                          WHERE g.gasUsuario = ? AND g.gasFecha >= ? AND g.gasFecha < ?), 0) AS total_gastos,
                COALESCE((SELECT SUM(g.gasMonto)
                          FROM gastos g
                          INNER JOIN categorias c
                            ON c.idCategoria = g.gasCategoriaId
                           AND c.catModulo = 'gastos'
                          WHERE g.gasUsuario = ? AND g.gasFecha >= ? AND g.gasFecha < ?
                            AND c.catPrioritaria = 1), 0) AS gastos_prioritarios,
                COALESCE((SELECT SUM(a.ahorMonto) FROM ahorro a
                          WHERE a.ahorUsuario = ? AND a.ahorFecha >= ? AND a.ahorFecha < ?), 0) AS ahorros_registrados,
                COALESCE((SELECT SUM(ap.apmMonto)
                          FROM aporte_meta ap
                          INNER JOIN meta m ON m.idMeta = ap.apmMeta
                          WHERE m.metUsuario = ? AND ap.apmFecha >= ? AND ap.apmFecha < ?), 0) AS aportes_metas";
    $stmt = $conexion->prepare($sql);
    if (!$stmt) {
        error_log("No fue posible preparar el resumen de presupuesto: " . $conexion->error);
        throw new RuntimeException("No fue posible cargar el presupuesto.");
    }

    if (!$stmt->bind_param(
        "issississississ",
        $usuarioId, $inicioMes, $inicioMesSiguiente,
        $usuarioId, $inicioMes, $inicioMesSiguiente,
        $usuarioId, $inicioMes, $inicioMesSiguiente,
        $usuarioId, $inicioMes, $inicioMesSiguiente,
        $usuarioId, $inicioMes, $inicioMesSiguiente
    )) {
        error_log("No fue posible enlazar los parámetros del resumen de presupuesto: " . $stmt->error);
        $stmt->close();
        throw new RuntimeException("No fue posible cargar el presupuesto.");
    }

    if (!$stmt->execute()) {
        error_log("No fue posible consultar el resumen de presupuesto: " . $stmt->error);
        $stmt->close();
        throw new RuntimeException("No fue posible cargar el presupuesto.");
    }

    $resultado = $stmt->get_result();
    if (!$resultado) {
        error_log("No fue posible obtener el resumen de presupuesto: " . $stmt->error);
        $stmt->close();
        throw new RuntimeException("No fue posible cargar el presupuesto.");
    }

    $resumen = $resultado->fetch_assoc();
    $resultado->free();
    $stmt->close();
    if (!$resumen) {
        error_log("La consulta del resumen de presupuesto no devolvió resultados.");
        throw new RuntimeException("No fue posible cargar el presupuesto.");
    }

    $nombresMeses = [
        1 => "enero", 2 => "febrero", 3 => "marzo", 4 => "abril",
        5 => "mayo", 6 => "junio", 7 => "julio", 8 => "agosto",
        9 => "septiembre", 10 => "octubre", 11 => "noviembre", 12 => "diciembre"
    ];
    $totalIngresos = (float) $resumen["total_ingresos"];
    $totalGastos = (float) $resumen["total_gastos"];
    $totalAhorros = (float) $resumen["ahorros_registrados"];
    $totalMetas = (float) $resumen["aportes_metas"];
    $resumen["total_restante"] = $totalIngresos - $totalGastos - $totalAhorros - $totalMetas;
    $resumen["mes_actual"] = $nombresMeses[(int) $fechaMes->format("n")] . " " . $fechaMes->format("Y");

    return $resumen;
}
