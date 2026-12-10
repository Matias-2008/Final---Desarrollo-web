<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$host = '<IP_TAILSCALE>';
$db   = 'proyecto_acceso';
$user = 'puente';
$pass = '<CLAVE_BD>';

mysqli_report(MYSQLI_REPORT_OFF);
$conn = mysqli_init();
mysqli_options($conn, MYSQLI_OPT_CONNECT_TIMEOUT, 2);
@mysqli_real_connect($conn, $host, $user, $pass, $db, 3306);
if ($conn->connect_error) {
    $conn = mysqli_init();
    mysqli_options($conn, MYSQLI_OPT_CONNECT_TIMEOUT, 2);
    @mysqli_real_connect($conn, '127.0.0.1', 'root', '', $db, 3306);
}

if (!$conn || $conn->connect_error) {
    http_response_code(503);
    echo json_encode(['error' => 'Sin conexion con la base de datos'], JSON_UNESCAPED_UNICODE);
    exit;
}

$conn->set_charset('utf8mb4');

$sql = "SELECT a.id_acceso, a.fecha_hora, a.uid_leido, a.resultado, a.motivo, "
     . "COALESCE(l.nombre, 'Principal') AS lector, "
     . "COALESCE(NULLIF(TRIM(a.nombre_usuario), ''), "
     . "TRIM(CONCAT(COALESCE(u.nombres, ''), ' ', COALESCE(u.apellidos, '')))) AS persona "
     . "FROM accesos a "
     . "LEFT JOIN lectores l ON a.id_lector = l.id_lector "
     . "LEFT JOIN tarjetas t ON a.id_tarjeta = t.id_tarjeta "
     . "LEFT JOIN usuarios u ON t.id_usuario = u.id_usuario "
     . "ORDER BY a.fecha_hora DESC, a.id_acceso DESC LIMIT 50";

$res = $conn->query($sql);
$accesos = [];
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $row['id_acceso'] = (int) $row['id_acceso'];
        $row['persona'] = mb_strtoupper(trim($row['persona']), 'UTF-8');
        $accesos[] = $row;
    }
}

echo json_encode(['accesos' => $accesos], JSON_UNESCAPED_UNICODE);
