<?php
// ============================================================
//  registrar.php  -  Recibe lecturas del puente (laptop) y las
//  guarda en la base de datos de InfinityFree.
//  Requiere cabecera:  X-Token: <NUBE_TOKEN>
// ============================================================
require __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
mysqli_report(MYSQLI_REPORT_OFF);

function responder($codigo, $datos) {
    http_response_code($codigo);
    echo json_encode($datos);
    exit;
}

// ---- Seguridad: token compartido ----
$token = $_SERVER['HTTP_X_TOKEN'] ?? ($_POST['token'] ?? '');
if (!defined('NUBE_TOKEN') || !hash_equals(NUBE_TOKEN, (string) $token)) {
    responder(403, ['ok' => false, 'error' => 'token invalido']);
}

// ---- Leer datos (JSON o formulario) ----
$cuerpo = file_get_contents('php://input');
$data = json_decode($cuerpo, true);
if (!is_array($data)) {
    $data = $_POST;
}

$uid        = strtoupper(trim((string) ($data['uid_leido'] ?? '')));
$resultado  = trim((string) ($data['resultado'] ?? ''));
$motivo     = trim((string) ($data['motivo'] ?? ''));
$nombre     = trim((string) ($data['nombre_usuario'] ?? ''));
$id_lector  = (int) ($data['id_lector'] ?? 1);
$id_tarjeta = (isset($data['id_tarjeta']) && $data['id_tarjeta'] !== null && $data['id_tarjeta'] !== '')
    ? (int) $data['id_tarjeta'] : null;
$fecha      = trim((string) ($data['fecha_hora'] ?? ''));

if ($uid === '' || !in_array($resultado, ['permitido', 'denegado'], true)) {
    responder(400, ['ok' => false, 'error' => 'datos incompletos']);
}

// ---- Conexion a la base de InfinityFree ----
$conn = mysqli_init();
mysqli_options($conn, MYSQLI_OPT_CONNECT_TIMEOUT, 5);
@mysqli_real_connect($conn, $host, $user, $pass, $db, 3306);
if ($conn->connect_error) {
    responder(500, ['ok' => false, 'error' => 'db']);
}

// Validar que la tarjeta exista (si no, se guarda NULL)
if ($id_tarjeta !== null) {
    $st = $conn->prepare('SELECT 1 FROM tarjetas WHERE id_tarjeta = ?');
    $st->bind_param('i', $id_tarjeta);
    $st->execute();
    $st->store_result();
    if ($st->num_rows === 0) {
        $id_tarjeta = null;
    }
    $st->close();
}

// Validar lector
$st = $conn->prepare('SELECT 1 FROM lectores WHERE id_lector = ?');
$st->bind_param('i', $id_lector);
$st->execute();
$st->store_result();
if ($st->num_rows === 0) {
    $id_lector = 1;
}
$st->close();

// ---- Insertar ----
if ($fecha === '') {
    $st = $conn->prepare(
        'INSERT INTO accesos (uid_leido, id_tarjeta, id_lector, resultado, motivo, nombre_usuario)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $st->bind_param('siisss', $uid, $id_tarjeta, $id_lector, $resultado, $motivo, $nombre);
} else {
    $st = $conn->prepare(
        'INSERT INTO accesos (uid_leido, id_tarjeta, id_lector, fecha_hora, resultado, motivo, nombre_usuario)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $st->bind_param('siissss', $uid, $id_tarjeta, $id_lector, $fecha, $resultado, $motivo, $nombre);
}

if (!$st->execute()) {
    responder(500, ['ok' => false, 'error' => 'insert', 'detalle' => $st->error]);
}

$id_nuevo = $st->insert_id;
$st->close();
$conn->close();

responder(200, ['ok' => true, 'id_acceso' => $id_nuevo]);
