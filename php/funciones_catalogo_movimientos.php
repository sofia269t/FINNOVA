<?php
function obtenerOpcionesNombreMovimiento(mysqli $conexion, string $tipo): array
{
    if (!in_array($tipo, ["ingreso", "gasto"], true)) {
        throw new InvalidArgumentException("El tipo de movimiento no es válido.");
    }

    $stmt = $conexion->prepare(
        "SELECT idCatalogo, catNombre
         FROM catalogo_movimientos
         WHERE catTipo = ? AND catActivo = 1
         ORDER BY catNombre"
    );
    if (!$stmt) {
        error_log("No se pudo preparar la consulta del catálogo: " . $conexion->error);
        throw new RuntimeException("No fue posible cargar las opciones de nombres.");
    }

    $stmt->bind_param("s", $tipo);
    if (!$stmt->execute()) {
        error_log("No se pudo consultar el catálogo: " . $stmt->error);
        $stmt->close();
        throw new RuntimeException("No fue posible cargar las opciones de nombres.");
    }

    $opciones = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $opciones;
}

function resolverNombreMovimiento(
    mysqli $conexion,
    string $tipo,
    mixed $seleccion,
    mixed $nombrePersonalizado
): string {
    if (!in_array($tipo, ["ingreso", "gasto"], true)
        || !is_string($seleccion) || !is_string($nombrePersonalizado)) {
        throw new InvalidArgumentException("Selecciona un nombre válido para el movimiento.");
    }

    if ($seleccion === "otro") {
        $nombre = trim($nombrePersonalizado);
        $longitud = preg_match_all('/./us', $nombre, $coincidencias);
        if ($nombre === "" || $longitud === false || $longitud > 100) {
            throw new InvalidArgumentException(
                "Escribe un nombre de hasta 100 caracteres para la opción Otro."
            );
        }
        return $nombre;
    }

    $idCatalogo = filter_var(
        $seleccion,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );
    if ($idCatalogo === false) {
        throw new InvalidArgumentException("Selecciona un nombre válido para el movimiento.");
    }

    $stmt = $conexion->prepare(
        "SELECT catNombre
         FROM catalogo_movimientos
         WHERE idCatalogo = ? AND catTipo = ? AND catActivo = 1"
    );
    if (!$stmt) {
        error_log("No se pudo preparar la validación del nombre: " . $conexion->error);
        throw new RuntimeException("No fue posible validar el nombre seleccionado.");
    }

    $stmt->bind_param("is", $idCatalogo, $tipo);
    if (!$stmt->execute()) {
        error_log("No se pudo validar el nombre seleccionado: " . $stmt->error);
        $stmt->close();
        throw new RuntimeException("No fue posible validar el nombre seleccionado.");
    }

    $opcion = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$opcion) {
        throw new InvalidArgumentException("El nombre seleccionado ya no está disponible.");
    }

    return (string) $opcion["catNombre"];
}
