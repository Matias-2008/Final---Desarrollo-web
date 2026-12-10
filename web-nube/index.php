<?php
// Base de datos remota MariaDB (principal) con respaldo local
require __DIR__ . '/config.php';

mysqli_report(MYSQLI_REPORT_OFF);
$conn = mysqli_init();
mysqli_options($conn, MYSQLI_OPT_CONNECT_TIMEOUT, 2);
@mysqli_real_connect($conn, $host, $user, $pass, $db, 3306);
if ($conn->connect_error) {
    $conn = mysqli_init();
    mysqli_options($conn, MYSQLI_OPT_CONNECT_TIMEOUT, 2);
    @mysqli_real_connect($conn, '127.0.0.1', 'root', '', $db, 3306);
}
if ($conn->connect_error) {
    $error_db = 'Error de conexión con la base de datos: ' . $conn->connect_error;
    $conn = null;
}

$mensaje = '';


// Manejar Agregar Tarjeta
if (isset($_POST['accion']) && $_POST['accion'] === 'agregar' && $conn) {
    $nuevo_uid = mb_strtoupper(trim((string) ($_POST['uid'] ?? '')), 'UTF-8');
    $nombre_usuario = mb_strtoupper(trim((string) ($_POST['nombre_usuario'] ?? '')), 'UTF-8');
    $nombre_usuario = preg_replace('/\s+/u', ' ', $nombre_usuario);
    if (mb_strlen($nombre_usuario, 'UTF-8') > 16) {
        $nombre_usuario = mb_substr($nombre_usuario, 0, 16, 'UTF-8');
    }
    $longitudNombre = mb_strlen($nombre_usuario, 'UTF-8');

    if ($nuevo_uid === '' || $nombre_usuario === '') {
        $mensaje = "<div class='alert alert-danger'>Escribe el UID y el nombre del usuario.</div>";
    } elseif ($longitudNombre < 4) {
        $mensaje = "<div class='alert alert-warning'>El nombre del usuario debe tener entre 4 y 16 caracteres.</div>";
    } else {
        $id_usuario = 0;

        $stmt = $conn->prepare('SELECT id_usuario FROM usuarios WHERE UPPER(nombres) = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('s', $nombre_usuario);
            $stmt->execute();
            $stmt->bind_result($id_encontrado);
            if ($stmt->fetch()) {
                $id_usuario = (int) $id_encontrado;
            }
            $stmt->close();
        }

        if ($id_usuario === 0) {
            $stmt = $conn->prepare("INSERT INTO usuarios (nombres, apellidos, rol, activo) VALUES (?, '', 'estudiante', 1)");
            if ($stmt) {
                $stmt->bind_param('s', $nombre_usuario);
                if ($stmt->execute()) {
                    $id_usuario = (int) $conn->insert_id;
                    $codigo = 'U' . str_pad((string) $id_usuario, 3, '0', STR_PAD_LEFT);
                    $conn->query("UPDATE usuarios SET codigo = '$codigo' WHERE id_usuario = $id_usuario");
                }
                $stmt->close();
            }
        }

        if ($id_usuario === 0) {
            $mensaje = "<div class='alert alert-danger'>No se pudo guardar el usuario. Inténtalo de nuevo.</div>";
        } else {
            $nombre_mostrado = htmlspecialchars($nombre_usuario, ENT_QUOTES, 'UTF-8');

            $stmt = $conn->prepare('SELECT id_tarjeta FROM tarjetas WHERE uid = ? LIMIT 1');
            $existe = false;
            if ($stmt) {
                $stmt->bind_param('s', $nuevo_uid);
                $stmt->execute();
                $stmt->bind_result($id_tarjeta_existente);
                $existe = (bool) $stmt->fetch();
                $stmt->close();
            }

            if ($existe) {
                $stmt = $conn->prepare("UPDATE tarjetas SET id_usuario = ?, estado = 'activa' WHERE uid = ?");
                if ($stmt) {
                    $stmt->bind_param('is', $id_usuario, $nuevo_uid);
                    $accion_ok = $stmt->execute();
                    $stmt->close();
                } else {
                    $accion_ok = false;
                }
                $mensaje = $accion_ok
                    ? "<div class='alert alert-success'>Tarjeta $nuevo_uid actualizada y asignada a $nombre_mostrado.</div>"
                    : "<div class='alert alert-danger'>No se pudo actualizar la tarjeta.</div>";
            } else {
                $stmt = $conn->prepare("INSERT INTO tarjetas (uid, id_usuario, estado) VALUES (?, ?, 'activa')");
                if ($stmt) {
                    $stmt->bind_param('si', $nuevo_uid, $id_usuario);
                    $accion_ok = $stmt->execute();
                    $stmt->close();
                } else {
                    $accion_ok = false;
                }
                $mensaje = $accion_ok
                    ? "<div class='alert alert-success'>Tarjeta $nuevo_uid agregada y asignada a $nombre_mostrado.</div>"
                    : "<div class='alert alert-danger'>Error al agregar la tarjeta: " . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8') . "</div>";
            }
        }
    }
}

// Manejar Quitar / Desactivar Tarjeta
if (isset($_POST['accion']) && $_POST['accion'] === 'quitar' && $conn) {
    $tarjeta_id = intval($_POST['id_tarjeta'] ?? 0);
    if ($tarjeta_id > 0) {
        $conn->begin_transaction();

        $stmt = $conn->prepare('SELECT id_usuario, uid FROM tarjetas WHERE id_tarjeta = ?');
        $stmt->bind_param('i', $tarjeta_id);
        $stmt->execute();
        $stmt->bind_result($id_usuario_tarjeta, $uid_eliminada);
        $encontrada = $stmt->fetch();
        $stmt->close();

        if (!$encontrada) {
            $conn->rollback();
            $mensaje = "<div class='alert alert-warning'>La tarjeta ya no existe.</div>";
        } else {
            $uid_mostrado = htmlspecialchars($uid_eliminada, ENT_QUOTES, 'UTF-8');
            $conn->query("UPDATE accesos SET id_tarjeta = NULL WHERE id_tarjeta = $tarjeta_id");
            $conn->query("DELETE FROM tarjetas WHERE id_tarjeta = $tarjeta_id");
            $tarjeta_borrada = $conn->affected_rows;

            $usuario_borrado = false;
            if ($tarjeta_borrada > 0 && $id_usuario_tarjeta > 0) {
                $stmt = $conn->prepare('SELECT COUNT(*) FROM tarjetas WHERE id_usuario = ?');
                $stmt->bind_param('i', $id_usuario_tarjeta);
                $stmt->execute();
                $stmt->bind_result($tarjetas_del_usuario);
                $stmt->fetch();
                $stmt->close();

                if ($tarjetas_del_usuario == 0) {
                    $stmt = $conn->prepare('DELETE FROM usuarios WHERE id_usuario = ?');
                    $stmt->bind_param('i', $id_usuario_tarjeta);
                    $stmt->execute();
                    $usuario_borrado = ($stmt->affected_rows > 0);
                    $stmt->close();
                }
            }

            if ($tarjeta_borrada > 0) {
                $conn->commit();
                $detalle = $usuario_borrado ? ' y su usuario' : '';
                $mensaje = "<div class='alert alert-warning'>Tarjeta $uid_mostrado$detalle eliminada correctamente.</div>";
            } else {
                $conn->rollback();
                $mensaje = "<div class='alert alert-danger'>No se pudo eliminar la tarjeta: " . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8') . "</div>";
            }
        }
    }
}

// Obtener Historial de Accesos
$accesos = [];
if ($conn && empty($error_db)) {
    $res = $conn->query("SELECT a.id_acceso, a.uid_leido, a.fecha_hora, a.resultado, a.motivo, a.nombre_usuario, l.nombre as lector, u.nombres, u.apellidos FROM accesos a LEFT JOIN lectores l ON a.id_lector = l.id_lector LEFT JOIN tarjetas t ON a.id_tarjeta = t.id_tarjeta LEFT JOIN usuarios u ON t.id_usuario = u.id_usuario ORDER BY a.fecha_hora DESC, a.id_acceso DESC LIMIT 50");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $accesos[] = $row;
        }
    }
}

// Obtener Tarjetas Registradas
$tarjetas = [];
$usuarios = [];
if ($conn && empty($error_db)) {
    $res_t = $conn->query("SELECT t.id_tarjeta, t.uid, t.estado, t.asignada_en, u.nombres, u.apellidos FROM tarjetas t LEFT JOIN usuarios u ON t.id_usuario = u.id_usuario ORDER BY t.asignada_en DESC");
    if ($res_t) {
        while ($row = $res_t->fetch_assoc()) {
            $tarjetas[] = $row;
        }
    }
    $res_u = $conn->query("SELECT id_usuario, nombres, apellidos FROM usuarios");
    if ($res_u) {
        while ($row = $res_u->fetch_assoc()) {
            $usuarios[] = $row;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#050a0f">
    <title>SIS-ACCESS | Panel RFID · Ingeniería de Sistemas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --bg: #050a0f;
            --panel: #0b1620;
            --line: rgba(0,229,255,.18);
            --cyan: #00e5ff;
            --green: #39ff14;
            --amber: #ffb000;
            --red: #ff4d6d;
            --text: #e8fbff;
            --muted: #6f8b98;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; min-height: 100%; }
        body {
            background:
                radial-gradient(circle at 12% 8%, rgba(0,229,255,.10), transparent 32%),
                radial-gradient(circle at 88% 92%, rgba(57,255,20,.06), transparent 30%),
                linear-gradient(rgba(0,229,255,.035) 1px, transparent 1px),
                linear-gradient(90deg, rgba(0,229,255,.035) 1px, transparent 1px),
                var(--bg);
            background-size: auto, auto, 36px 36px, 36px 36px, auto;
            color: var(--text);
            font-family: "Segoe UI", Consolas, monospace;
            -webkit-text-size-adjust: 100%;
        }
        body::after {
            content: "";
            position: fixed;
            inset: 0;
            pointer-events: none;
            z-index: 9999;
            background: repeating-linear-gradient(0deg, rgba(0,0,0,.10) 0, rgba(0,0,0,.10) 1px, transparent 1px, transparent 4px);
            opacity: .12;
        }
        .mono, code { font-family: Consolas, "Courier New", monospace; }
        .navbar {
            background: linear-gradient(90deg, #06121a, #0a1c26) !important;
            border-bottom: 1px solid var(--line);
            box-shadow: 0 0 24px rgba(0,229,255,.12);
        }
        .navbar-brand {
            font-family: Consolas, monospace;
            letter-spacing: .08em;
            font-size: 1.05rem;
            color: var(--cyan) !important;
            text-shadow: 0 0 12px rgba(0,229,255,.5);
        }
        .dashboard { margin: 1.25rem 0; }
        .stat {
            border: 1px solid var(--line);
            border-radius: 8px;
            background: linear-gradient(160deg, rgba(11,22,32,.95), rgba(6,13,19,.95));
            padding: .85rem 1rem;
            height: 100%;
            box-shadow: inset 0 0 24px rgba(0,229,255,.03);
        }
        .stat-label {
            display: block;
            font-family: Consolas, monospace;
            font-size: .68rem;
            letter-spacing: .12em;
            color: var(--muted);
            margin-bottom: .35rem;
        }
        .stat-value {
            display: block;
            font-family: Consolas, monospace;
            font-size: 1.05rem;
            color: var(--cyan);
            word-break: break-all;
        }
        .stat-value.ok { color: var(--green); text-shadow: 0 0 10px rgba(57,255,20,.35); }
        .card {
            background: linear-gradient(160deg, rgba(11,22,32,.96), rgba(7,14,20,.96)) !important;
            border: 1px solid var(--line) !important;
            border-radius: 10px !important;
            box-shadow: 0 10px 30px rgba(0,0,0,.45), inset 0 0 30px rgba(0,229,255,.03) !important;
            margin-bottom: 1rem;
            position: relative;
            overflow: hidden;
        }
        .card::before {
            content: "";
            position: absolute;
            left: 0; top: 0;
            width: 3px; height: 100%;
            background: linear-gradient(var(--cyan), transparent);
        }
        .card:hover {
            border-color: rgba(0,229,255,.45) !important;
            box-shadow: 0 0 24px rgba(0,229,255,.12) !important;
        }
        .panel-heading {
            background: rgba(0,229,255,.07) !important;
            color: var(--cyan) !important;
            border-bottom: 1px solid var(--line) !important;
            font-family: Consolas, monospace;
            text-transform: uppercase;
            letter-spacing: .09em;
            font-size: .8rem;
            padding: .75rem 1rem;
        }
        .panel-heading.green { color: var(--green) !important; background: rgba(57,255,20,.06) !important; }
        .panel-heading.amber { color: var(--amber) !important; background: rgba(255,176,0,.06) !important; }
        .card-body { color: var(--text); }
        .form-label {
            font-family: Consolas, monospace;
            font-size: .78rem;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: var(--muted);
        }
        .form-control {
            background: #07121a !important;
            border: 1px solid rgba(0,229,255,.25) !important;
            color: var(--text) !important;
            font-family: Consolas, monospace;
        }
        .form-control:focus {
            border-color: var(--cyan) !important;
            box-shadow: 0 0 0 .2rem rgba(0,229,255,.15) !important;
        }
        .form-text { color: var(--muted) !important; }
        .btn {
            font-family: Consolas, monospace;
            text-transform: uppercase;
            letter-spacing: .06em;
            border-radius: 6px !important;
        }
        .btn-primary {
            background: linear-gradient(90deg, #00b8d4, #00e5ff) !important;
            border: 1px solid var(--cyan) !important;
            color: #021018 !important;
            font-weight: 700 !important;
            box-shadow: 0 0 16px rgba(0,229,255,.25);
        }
        .btn-primary:hover { box-shadow: 0 0 26px rgba(0,229,255,.5) !important; }
        .btn-danger {
            background: transparent !important;
            border: 1px solid rgba(255,77,109,.55) !important;
            color: var(--red) !important;
        }
        .btn-danger:hover { background: rgba(255,77,109,.12) !important; }
        .btn-light {
            background: rgba(0,229,255,.08) !important;
            border: 1px solid var(--line) !important;
            color: var(--cyan) !important;
        }
        .table {
            --bs-table-bg: transparent !important;
            --bs-table-color: var(--text) !important;
            color: var(--text) !important;
            font-size: .92rem;
            font-weight: 500;
        }
        .table thead th {
            background: rgba(0,229,255,.06) !important;
            color: var(--cyan) !important;
            border-bottom: 1px solid var(--line) !important;
            font-family: Consolas, monospace;
            text-transform: uppercase;
            letter-spacing: .05em;
            font-size: .74rem;
            position: sticky;
            top: 0;
            z-index: 2;
        }
        .table td, .table th {
            color: #e8fbff !important;
            border-color: rgba(0,229,255,.14) !important;
            vertical-align: middle;
        }
        .table-striped > tbody > tr:nth-of-type(odd) > * { background-color: rgba(0,229,255,.045) !important; }
        .table-hover > tbody > tr:hover > * { background-color: rgba(0,229,255,.12) !important; }
        .table code { color: #e8fbff !important; font-weight: 700; }
        .badge-estado {
            display: inline-block;
            padding: .25em .55em;
            border-radius: 4px;
            font-family: Consolas, monospace;
            font-size: .74rem;
            text-transform: uppercase;
            letter-spacing: .05em;
            border: 1px solid;
        }
        .badge-estado.permitido {
            color: var(--green);
            border-color: rgba(57,255,20,.45);
            background: rgba(57,255,20,.08);
            box-shadow: 0 0 10px rgba(57,255,20,.15);
        }
        .badge-estado.denegado {
            color: var(--red);
            border-color: rgba(255,77,109,.45);
            background: rgba(255,77,109,.08);
            box-shadow: 0 0 10px rgba(255,77,109,.15);
        }
        .fila-nueva > * { background-color: rgba(57,255,20,.16) !important; animation: destello 1.6s ease-out; }
        .fila-actual > * {
            background: linear-gradient(90deg, rgba(57,255,20,.22), rgba(0,229,255,.08)) !important;
            color: #ffffff !important;
            font-weight: 700 !important;
            border-top: 1px solid rgba(57,255,20,.55) !important;
            border-bottom: 1px solid rgba(57,255,20,.55) !important;
        }
        .fila-actual > *:first-child {
            border-left: 3px solid var(--green) !important;
            color: var(--green) !important;
        }
        .tabla-scroll {
            max-height: 320px;
            overflow: auto;
            -webkit-overflow-scrolling: touch;
            scrollbar-color: rgba(0,229,255,.35) transparent;
            scrollbar-width: thin;
        }
        .alert { border-radius: 8px !important; font-family: Consolas, monospace; font-size: .85rem; }
        .alert-danger { background: rgba(255,77,109,.10) !important; border-color: rgba(255,77,109,.4) !important; color: #ffb3c1 !important; }
        .alert-warning { background: rgba(255,176,0,.08) !important; border-color: rgba(255,176,0,.35) !important; color: #ffd58a !important; }
        .alert-success { background: rgba(57,255,20,.08) !important; border-color: rgba(57,255,20,.3) !important; color: #b9ffae !important; }
        .text-muted { color: var(--muted) !important; }
        .estado-alerta { color: var(--amber) !important; }
        footer {
            margin-top: 2.5rem;
            padding: 2rem 1.5rem 1.5rem;
            border-top: 1px solid var(--line);
            font-family: Consolas, monospace;
            color: var(--muted);
            background: linear-gradient(180deg, rgba(0,229,255,.04), transparent);
        }
        .footer-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 2rem;
            max-width: 1320px;
            margin: 0 auto 1.5rem;
        }
        .footer-col { flex: 1 1 240px; min-width: 210px; }
        .footer-col h4 {
            font-size: .76rem;
            letter-spacing: .14em;
            text-transform: uppercase;
            color: var(--cyan);
            margin: 0 0 .6rem;
        }
        .footer-brand {
            font-size: 1.05rem;
            font-weight: 700;
            letter-spacing: .08em;
            color: var(--text);
            margin-bottom: .55rem;
        }
        .footer-brand span { color: var(--green); text-shadow: 0 0 12px rgba(57,255,20,.4); }
        .footer-col p {
            font-size: .74rem;
            line-height: 1.55;
            margin: 0;
            color: var(--muted);
        }
        .footer-list { list-style: none; padding: 0; margin: 0; }
        .footer-list li {
            position: relative;
            font-size: .74rem;
            line-height: 1.6;
            color: var(--muted);
            padding-left: 1rem;
        }
        .footer-list li::before {
            content: ">";
            position: absolute;
            left: 0;
            color: var(--cyan);
        }
        .footer-member {
            font-size: .82rem;
            line-height: 1.35;
            color: var(--text);
            margin-bottom: .5rem;
        }
        .footer-member small {
            display: block;
            font-size: .66rem;
            letter-spacing: .05em;
            color: var(--muted);
        }
        .footer-bottom {
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: .5rem 1.5rem;
            max-width: 1320px;
            margin: 0 auto;
            padding-top: 1rem;
            border-top: 1px solid var(--line);
            font-size: .68rem;
            color: var(--muted);
        }
        .footer-bottom .live { color: var(--green); }
        .footer-dot {
            display: inline-block;
            width: 7px;
            height: 7px;
            margin-right: 6px;
            border-radius: 50%;
            background: var(--green);
            box-shadow: 0 0 8px var(--green);
            animation: pulso 1.6s infinite;
        }
        @keyframes pulso { 0%, 100% { opacity: 1; } 50% { opacity: .25; } }
        /* ---- Footer extendido con equipo y animaciones ---- */
        footer {
            margin-top: 3rem;
            padding: 3.5rem 1.5rem 2.5rem;
            min-height: 68vh;
            display: flex;
            flex-direction: column;
            justify-content: center;
            position: relative;
            overflow: hidden;
            font-family: Consolas, monospace;
            color: var(--muted);
            border-top: 1px solid var(--line);
            background:
                radial-gradient(circle at 20% 0%, rgba(0,229,255,.08), transparent 45%),
                radial-gradient(circle at 80% 100%, rgba(57,255,20,.07), transparent 45%),
                linear-gradient(180deg, rgba(0,229,255,.04), transparent);
        }
        .footer-inner { width: 100%; max-width: 1320px; margin: 0 auto; }
        .footer-hero { text-align: center; margin-bottom: 3rem; }
        .footer-title {
            font-size: 2rem;
            letter-spacing: .18em;
            text-transform: uppercase;
            margin: 0 0 .5rem;
            background: linear-gradient(90deg, var(--cyan), var(--green), var(--cyan));
            background-size: 200% auto;
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            animation: brilloTexto 5s linear infinite;
        }
        @keyframes brilloTexto { to { background-position: 200% center; } }
        .footer-sub { font-size: 1rem; color: var(--muted); margin: 0 auto; max-width: 760px; line-height: 1.6; }
        .team { display: flex; flex-wrap: wrap; justify-content: center; gap: 3rem; margin-top: 2.5rem; }
        .member-card {
            display: flex;
            flex-direction: column;
            align-items: center;
            width: 300px;
            opacity: 0;
            transform: translateY(30px);
            transition: transform .6s ease, opacity .6s ease;
        }
        .footer-visible .member-card { opacity: 1; transform: translateY(0); }
        .footer-visible .member-card:nth-child(2) { transition-delay: .15s; }
        .avatar {
            position: relative;
            width: 175px;
            height: 175px;
            border-radius: 50%;
            padding: 4px;
            background: linear-gradient(135deg, var(--cyan), var(--green));
            animation: flotar 4s ease-in-out infinite, aroGlow 3s ease-in-out infinite;
        }
        .member-card:nth-child(2) .avatar { animation-delay: .9s, 1.2s; }
        .avatar img {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
            object-position: center 30%;
            display: block;
            filter: saturate(1.05) contrast(1.03);
            transition: transform .4s ease;
        }
        .member-card:hover .avatar img { transform: scale(1.08); }
        @keyframes flotar { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-10px); } }
        @keyframes aroGlow {
            0%, 100% { box-shadow: 0 0 14px rgba(0,229,255,.35); }
            50% { box-shadow: 0 0 30px rgba(57,255,20,.55); }
        }
        .member-name {
            margin-top: 1.15rem;
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--text);
            text-align: center;
            line-height: 1.3;
        }
        .member-role { margin-top: .35rem; font-size: .88rem; letter-spacing: .06em; color: var(--cyan); text-align: center; }
        .footer-mission {
            display: flex;
            flex-wrap: wrap;
            gap: 2.5rem;
            margin: 3rem 0 2.5rem;
            padding-top: 2.5rem;
            border-top: 1px solid var(--line);
        }
        .footer-mission .footer-col { flex: 1 1 260px; }
        .footer-col h4 { font-size: .98rem; letter-spacing: .14em; text-transform: uppercase; color: var(--cyan); margin: 0 0 .8rem; }
        .footer-col p, .footer-list li { font-size: .95rem; line-height: 1.7; color: var(--muted); }
        .footer-col p { margin: 0 0 .8rem; }
        .footer-col .lead { font-size: 1.06rem; color: var(--text); line-height: 1.7; }
        .footer-list { list-style: none; padding: 0; margin: 0; }
        .footer-list li { position: relative; padding-left: 1.2rem; margin-bottom: .45rem; }
        .footer-list li::before {
            content: ">";
            position: absolute; left: 0;
            color: var(--cyan);
            animation: parpadeo 1.8s steps(2, start) infinite;
        }
        @keyframes parpadeo { 0%, 100% { opacity: 1; } 50% { opacity: .2; } }
        .footer-bottom {
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: .6rem 1.5rem;
            padding-top: 1.5rem;
            border-top: 1px solid var(--line);
            font-size: .82rem;
            color: var(--muted);
        }
        .footer-dot {
            display: inline-block;
            width: 9px; height: 9px;
            margin-right: 7px;
            border-radius: 50%;
            background: var(--green);
            box-shadow: 0 0 10px var(--green);
            animation: pulso 1.6s infinite;
        }
        /* ---- Secciones apiladas y acordeones ---- */
        .footer-sections { display: flex; flex-direction: column; gap: 2.6rem; margin: 3rem 0 2.5rem; }
        .footer-block { padding-top: 2rem; border-top: 1px solid var(--line); }
        .footer-block h4 {
            display: inline-block;
            position: relative;
            font-size: 1.5rem;
            font-weight: 700;
            letter-spacing: .1em;
            text-transform: uppercase;
            color: var(--cyan);
            margin: 0 0 1rem;
            animation: subir .8s ease both;
        }
        .footer-block h4::after {
            content: "";
            display: block;
            height: 3px;
            width: 58px;
            margin-top: .5rem;
            border-radius: 3px;
            background: linear-gradient(90deg, var(--cyan), var(--green));
            background-size: 200% auto;
            animation: brilloTexto 3s linear infinite;
        }
        .footer-block p { font-size: 1.08rem; line-height: 1.85; color: var(--muted); margin: 0 0 1rem; }
        .footer-block .lead { font-size: 1.22rem; color: var(--text); line-height: 1.8; }
        @keyframes subir { from { opacity: 0; transform: translateY(16px); } to { opacity: 1; transform: translateY(0); } }
        .acordeon { display: flex; flex-direction: column; gap: .8rem; }
        .item {
            background: rgba(0,229,255,.04);
            border: 1px solid var(--line);
            border-radius: 12px;
            padding: .95rem 1.2rem;
            transition: transform .3s ease, border-color .3s ease, box-shadow .3s ease, background .3s ease;
        }
        .item:hover { transform: translateX(6px); border-color: var(--cyan); box-shadow: 0 0 20px rgba(0,229,255,.15); }
        .item[open] { border-color: var(--green); background: rgba(57,255,20,.05); box-shadow: 0 0 22px rgba(57,255,20,.12); }
        .item summary {
            cursor: pointer;
            list-style: none;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            font-size: 1.14rem;
            font-weight: 700;
            letter-spacing: .02em;
            color: var(--text);
        }
        .item summary::-webkit-details-marker { display: none; }
        .item summary::after {
            content: "+";
            font-size: 1.5rem;
            line-height: 1;
            color: var(--cyan);
            transition: transform .3s ease, color .3s ease;
        }
        .item[open] summary::after { transform: rotate(45deg); color: var(--green); }
        .item p {
            margin: .8rem 0 0;
            font-size: 1.02rem;
            line-height: 1.75;
            color: var(--muted);
            animation: desplegar .35s ease both;
        }
        @keyframes desplegar { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: translateY(0); } }
        .row { display: flex; flex-wrap: wrap; margin: 0 -.75rem; }
        .row > * { padding: 0 .75rem; }
        .col-12 { flex: 0 0 100%; max-width: 100%; }
        .col-6 { flex: 0 0 50%; max-width: 50%; }
        .container-fluid { width: 100%; padding-left: 1rem; padding-right: 1rem; }
        .my-3 { margin-top: 1rem !important; margin-bottom: 1rem !important; }
        .mb-3 { margin-bottom: 1rem !important; }
        .mb-0 { margin-bottom: 0 !important; }
        .p-0 { padding: 0 !important; }
        .text-uppercase { text-transform: uppercase !important; }
        .text-center { text-align: center !important; }
        .text-nowrap { white-space: nowrap !important; }
        .small { font-size: .82rem !important; }
        @media (min-width: 768px) {
            .container-md { max-width: 1320px; margin-left: auto; margin-right: auto; }
            .col-md-3 { flex: 0 0 25%; max-width: 25%; }
            .col-md-4 { flex: 0 0 33.333333%; max-width: 33.333333%; }
            .col-md-8 { flex: 0 0 66.666667%; max-width: 66.666667%; }
            .card { margin-bottom: 20px; }
        }
        @media (max-width: 575.98px) {
            .navbar-brand { font-size: .9rem; }
            .panel-heading { font-size: .74rem; }
            .tabla-scroll { max-height: 55vh; }
            .table { font-size: .84rem; }
            .table th, .table td { padding-left: .5rem; padding-right: .5rem; }
            .table code { font-size: .9em; }
            .stat-value { font-size: .9rem; }
        }
        @keyframes destello { 0% { background-color: rgba(57,255,20,.38); } 100% { background-color: rgba(57,255,20,.16); } }
        /* Seccion codigo */
        .seccion-codigo { margin: 3rem auto 0; padding: 0 1rem; max-width: 1320px; }
        .seccion-codigo-inner {
            position: relative;
            overflow: hidden;
            text-align: center;
            padding: 3rem 1.5rem;
            border: 1px solid var(--line);
            border-radius: 18px;
            background:
                radial-gradient(120% 140% at 50% 0%, rgba(0,229,255,.12), transparent 60%),
                linear-gradient(160deg, rgba(11,22,32,.95), rgba(5,10,15,.95));
            box-shadow: 0 0 0 1px rgba(0,229,255,.05), 0 20px 60px rgba(0,0,0,.55);
            animation: aparecer-codigo .7s ease both;
        }
        .seccion-codigo-inner::before {
            content: "";
            position: absolute;
            inset: -40% -10% auto;
            height: 160%;
            background: conic-gradient(from 0deg, transparent, rgba(0,229,255,.10), transparent 40%);
            animation: girar-codigo 12s linear infinite;
            pointer-events: none;
        }
        @keyframes girar-codigo { to { transform: rotate(360deg); } }
        @keyframes aparecer-codigo { from { opacity: 0; transform: translateY(18px); } to { opacity: 1; transform: translateY(0); } }
        .codigo-tag {
            position: relative;
            display: inline-block;
            font-size: .74rem;
            letter-spacing: .28em;
            text-transform: uppercase;
            color: var(--green);
            border: 1px solid rgba(57,255,20,.35);
            border-radius: 999px;
            padding: .35rem .9rem;
            margin-bottom: 1.1rem;
            background: rgba(57,255,20,.06);
        }
        .seccion-codigo h2 {
            position: relative;
            margin: 0 0 .8rem;
            font-size: clamp(1.5rem, 4vw, 2.3rem);
            color: var(--text);
            letter-spacing: .02em;
        }
        .seccion-codigo h2 span { color: var(--cyan); }
        .seccion-codigo p {
            position: relative;
            max-width: 680px;
            margin: 0 auto 1.8rem;
            color: var(--muted);
            font-size: 1.02rem;
            line-height: 1.75;
        }
        .btn-codigo {
            position: relative;
            display: inline-flex;
            align-items: center;
            gap: .6rem;
            padding: .9rem 1.8rem;
            border-radius: 999px;
            font-weight: 700;
            letter-spacing: .04em;
            color: #031014;
            text-decoration: none;
            background: linear-gradient(120deg, var(--cyan), var(--green));
            box-shadow: 0 12px 30px rgba(0,229,255,.28);
            transition: transform .25s ease, box-shadow .25s ease, filter .25s ease;
        }
        .btn-codigo:hover {
            transform: translateY(-3px);
            box-shadow: 0 18px 42px rgba(57,255,20,.35);
            filter: brightness(1.06);
            color: #031014;
        }
        .btn-codigo span { transition: transform .25s ease; }
        .btn-codigo:hover span { transform: translateX(5px); }
    </style>
</head>
<body>
    <nav class="navbar navbar-dark px-2 px-sm-4 py-2 py-sm-3">
        <span class="navbar-brand mb-0">INGENIERÍA DE SISTEMAS</span>
    </nav>
    <div class="container-fluid container-md my-3 my-sm-4 px-2 px-sm-4">
        <?php if (!empty($error_db)) echo "<div class='alert alert-danger'>$error_db</div>"; ?>
        <?= $mensaje ?>

        <section class="dashboard row g-3">
            <div class="col-6 col-md-3">
                <div class="stat">
                    <span class="stat-label">ESTADO DEL SISTEMA</span>
                    <span class="stat-value ok">OPERATIVO</span>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat">
                    <span class="stat-label">BASE DE DATOS</span>
                    <span class="stat-value">MARIADB · REMOTA</span>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat">
                    <span class="stat-label">ÚLTIMO UID LEÍDO</span>
                    <span class="stat-value mono" id="ultimo-uid"><?= !empty($accesos) ? htmlspecialchars($accesos[0]['uid_leido'], ENT_QUOTES, 'UTF-8') : '—' ?></span>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat">
                    <span class="stat-label">TARJETAS REGISTRADAS</span>
                    <span class="stat-value mono" id="total-registros"><?= count($tarjetas) ?></span>
                </div>
            </div>
        </section>

        <div class="row g-3 g-md-4">
            <!-- Formulario Agregar Tarjeta -->
            <div class="col-12 col-md-4">
                <div class="card">
                    <div class="panel-heading cyan">[ + ] Registrar / Agregar ID RFID</div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="accion" value="agregar">
                            <div class="mb-3">
                                <label class="form-label">UID de Tarjeta / Llavero:</label>
                                <input type="text" class="form-control" name="uid" required placeholder="Ej: 8A6BEE8B" value="8A6BEE8B">
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="nombre_usuario">Nombre del usuario:</label>
                                <input type="text" class="form-control text-uppercase" id="nombre_usuario" name="nombre_usuario" required minlength="4" maxlength="16" list="lista_usuarios" placeholder="Ej: juan perez" autocomplete="off" oninput="this.value = this.value.toUpperCase()">
                                <datalist id="lista_usuarios">
                                    <?php foreach ($usuarios as $u): ?>
                                        <?php $nombreExistente = mb_strtoupper(trim($u['nombres'] . ' ' . ($u['apellidos'] ?? '')), 'UTF-8'); ?>
                                        <option value="<?= htmlspecialchars($nombreExistente, ENT_QUOTES, 'UTF-8') ?>"></option>
                                    <?php endforeach; ?>
                                </datalist>
                                <div class="form-text">Entre 4 y 16 caracteres (límite del LCD). Se guardará en MAYÚSCULAS.</div>
                            </div>
                            <button type="submit" class="btn btn-primary w-100">Agregar ID</button>
                        </form>
                    </div>
                </div>

                <!-- Lista de Tarjetas -->
                <div class="card">
                    <div class="panel-heading amber">[ DB ] Tarjetas Registradas</div>
                    <div class="card-body p-0">
                        <div class="table-responsive tabla-scroll">
                            <table class="table table-sm table-striped mb-0">
                                <thead>
                                    <tr>
                                        <th>UID</th>
                                        <th>Usuario</th>
                                        <th>Acción</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($tarjetas as $t): ?>
                                    <tr>
                                        <td><code><?= $t['uid'] ?></code></td>
                                        <td><?= mb_strtoupper(trim((string) ($t['nombres'] ?? '')), 'UTF-8') ?: 'SIN ASIGNAR' ?></td>
                                        <td>
                                            <form method="POST" style="display:inline;">
                                                <input type="hidden" name="accion" value="quitar">
                                                <input type="hidden" name="id_tarjeta" value="<?= $t['id_tarjeta'] ?>">
                                                <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('¿Quitar tarjeta?');">Quitar</button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Historial de Accesos -->
            <div class="col-12 col-md-8">
                <div class="card">
                    <div class="panel-heading green d-flex justify-content-between align-items-center gap-2">
                        <span>Historial de Accesos en Tiempo Real</span>
                        <div class="d-flex align-items-center gap-2">
                            <small id="estado-tiempo-real" class="text-muted">Conectando...</small>
                            <button class="btn btn-light btn-sm text-nowrap" onclick="actualizarAccesos();">↻ Actualizar</button>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <p class="small text-muted d-md-none mb-1 px-3">Desliza la tabla para ver todas las columnas →</p>
                        <div class="table-responsive tabla-scroll">
                            <table class="table table-sm table-striped table-hover mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <th>ID</th>
                                        <th>Fecha / Hora</th>
                                        <th>UID Leído</th>
                                        <th>Usuario</th>
                                        <th>Lector</th>
                                        <th>Resultado</th>
                                        <th>Motivo</th>
                                    </tr>
                                </thead>
                                <tbody id="cuerpo-accesos">
                                    <?php if (empty($accesos)): ?>
                                    <tr><td colspan="7" class="text-center py-3">No hay registros de accesos todavía.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($accesos as $indice => $a): ?>
                                        <?php
                                        $nombreAcceso = mb_strtoupper(trim((string) ($a['nombre_usuario'] ?? '')), 'UTF-8');
                                        if ($nombreAcceso === '') {
                                            $nombreAcceso = mb_strtoupper(trim((string) ($a['nombres'] ?? '') . ' ' . (string) ($a['apellidos'] ?? '')), 'UTF-8');
                                        }
                                        ?>
                                        <tr class="<?= $indice === 0 ? 'fila-actual' : '' ?>">
                                            <td><?= $a['id_acceso'] ?></td>
                                            <td><?= $a['fecha_hora'] ?></td>
                                            <td><code><?= $a['uid_leido'] ?></code></td>
                                            <td><?= $nombreAcceso !== '' ? $nombreAcceso : 'DESCONOCIDO' ?></td>
                                            <td><?= $a['lector'] ?? 'Principal' ?></td>
                                            <td>
                                                <?php if ($a['resultado'] == 'permitido'): ?>
                                                    <span class="badge-estado permitido">Permitido</span>
                                                 <?php else: ?>
                                                     <span class="badge-estado denegado">Denegado</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= $a['motivo'] ?: '-' ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script>
    (function () {
        const cuerpo = document.getElementById('cuerpo-accesos');
        const estado = document.getElementById('estado-tiempo-real');
        let ultimoId = 0;
        let primerCiclo = true;

        function celda(texto) {
            const td = document.createElement('td');
            td.textContent = texto === null || texto === undefined ? '' : texto;
            return td;
        }

        function dibujar(accesos) {
            if (!Array.isArray(accesos)) return;
            cuerpo.replaceChildren();

            if (accesos.length === 0) {
                const tr = document.createElement('tr');
                const td = celda('No hay registros de accesos todavía.');
                td.colSpan = 7;
                td.className = 'text-center py-3';
                tr.appendChild(td);
                cuerpo.appendChild(tr);
                return;
            }

            accesos.forEach(function (a, indice) {
                const tr = document.createElement('tr');
                const clases = [];
                if (indice === 0) clases.push('fila-actual');
                if (!primerCiclo && Number(a.id_acceso) > ultimoId) clases.push('fila-nueva');
                if (clases.length) tr.className = clases.join(' ');
                tr.appendChild(celda(a.id_acceso));
                tr.appendChild(celda(a.fecha_hora));

                const uidTd = document.createElement('td');
                const code = document.createElement('code');
                code.textContent = a.uid_leido;
                uidTd.appendChild(code);
                tr.appendChild(uidTd);

                tr.appendChild(celda(a.persona || 'DESCONOCIDO'));
                tr.appendChild(celda(a.lector || 'Principal'));

                const resultadoTd = document.createElement('td');
                const badge = document.createElement('span');
                badge.className = 'badge-estado ' + (a.resultado === 'permitido' ? 'permitido' : 'denegado');
                badge.textContent = a.resultado === 'permitido' ? 'Permitido' : 'Denegado';
                resultadoTd.appendChild(badge);
                tr.appendChild(resultadoTd);

                tr.appendChild(celda(a.motivo || '-'));
                cuerpo.appendChild(tr);
            });

            document.getElementById('ultimo-uid').textContent = accesos[0].uid_leido || '—';
            ultimoId = Math.max.apply(null, accesos.map(function (a) { return Number(a.id_acceso) || 0; }));
            primerCiclo = false;
        }

        function actualizar() {
            fetch('api_accesos.php', { cache: 'no-store' })
                .then(function (r) {
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    return r.json();
                })
                .then(function (datos) {
                    dibujar(datos.accesos);
                    estado.textContent = 'Actualizado ' + new Date().toLocaleTimeString();
                    estado.className = 'text-muted';
                })
                .catch(function () {
                    estado.textContent = 'Sin conexión, reintentando...';
                    estado.className = 'estado-alerta';
                });
        }

        window.actualizarAccesos = actualizar;
        actualizar();
        setInterval(actualizar, 1500);
    })();
    </script>
    <section id="seccion-codigo" class="seccion-codigo">
        <div class="seccion-codigo-inner">
            <span class="codigo-tag">Código abierto</span>
            <h2>¿Quieres ver <span>cómo está hecho</span>?</h2>
            <p>Explora todo el código del proyecto en un solo lugar: Arduino, Python, PHP, la base de datos y el despliegue en la nube.</p>
            <a class="btn-codigo" href="codigo.html">Ver el código del proyecto <span aria-hidden="true">→</span></a>
        </div>
    </section>
    <footer id="pie-sitio">
        <div class="footer-inner">
            <div class="footer-hero">
                <h3 class="footer-title">Nuestro Equipo</h3>
                <p class="footer-sub">Sistema de registro de usuarios y control de acceso RFID, desarrollado como proyecto para la feria de Ingeniería de Sistemas.</p>
                <div class="team">
                    <div class="member-card">
                        <div class="avatar"><img src="Matias.jpeg" alt="Matías Manuel Guerrero Acuña"></div>
                        <div class="member-name">Matías Manuel Guerrero Acuña</div>
                        <div class="member-role">Desarrollo web y sistemas digitales</div>
                    </div>
                    <div class="member-card">
                        <div class="avatar"><img src="Gonzalo.jpeg" alt="Gonzalo Fernando Barrientos López"></div>
                        <div class="member-name">Gonzalo Fernando Barrientos López</div>
                        <div class="member-role">Base de datos e integración</div>
                    </div>
                </div>
            </div>

            <div class="footer-sections">
                <section class="footer-block">
                    <h4>Motivo del proyecto</h4>
                    <p class="lead">Registrar a los usuarios para un control de acceso eficiente: autorizar la entrada de personas y clientes, optimizar su flujo y mejorar los registros de tiempo con total trazabilidad de cada ingreso.</p>
                    <p>El sistema nace de la necesidad de ordenar y automatizar el ingreso a un espacio, reemplazando el control manual por una identificación con tarjetas RFID. Cada lectura queda guardada con fecha y hora, lo que permite saber quién entró, cuándo y con qué resultado, y así detectar patrones, medir tiempos de permanencia y respaldar la toma de decisiones.</p>
                    <p>Además de mejorar la seguridad, el proyecto optimiza la experiencia de las personas: el acceso es rápido, sin filas ni registros en papel, y la información se actualiza en tiempo real tanto en el panel local como en la web. Esto reduce errores, ahorra tiempo y genera un historial confiable y auditable.</p>
                    <p>Finalmente, este desarrollo es nuestra práctica profesional: integramos hardware (Arduino), software (PHP y Python), bases de datos y despliegue en la nube, aplicando en un caso real lo aprendido en desarrollo web, bases de datos y sistemas digitales.</p>
                </section>

                <section class="footer-block">
                    <h4>¿Qué resuelve?</h4>
                    <div class="acordeon">
                        <details class="item">
                            <summary>Registro de usuarios y tarjetas RFID</summary>
                            <p>Permite dar de alta a cada persona y vincularle una tarjeta RFID única, guardando sus datos en la base de datos para identificarla en cada ingreso.</p>
                        </details>
                        <details class="item">
                            <summary>Autorización o denegación en tiempo real</summary>
                            <p>Al pasar la tarjeta, el sistema consulta al instante si está activa y si el usuario puede entrar; muestra el resultado en el LCD y acciona la puerta.</p>
                        </details>
                        <details class="item">
                            <summary>Optimización del flujo de personas y clientes</summary>
                            <p>Agiliza el paso de las personas evitando registros manuales y filas, lo que mejora la atención y el orden en la entrada.</p>
                        </details>
                        <details class="item">
                            <summary>Mejora de los registros de tiempo y auditoría</summary>
                            <p>Cada acceso se guarda con fecha y hora exactas, creando un historial confiable que sirve para controlar horarios y revisar incidencias.</p>
                        </details>
                        <details class="item">
                            <summary>Control seguro y ordenado de los accesos</summary>
                            <p>Centraliza la información y evita ingresos no autorizados, manteniendo la seguridad del espacio y la trazabilidad de cada movimiento.</p>
                        </details>
                    </div>
                </section>

                <section class="footer-block">
                    <h4>Tecnologías</h4>
                    <div class="acordeon">
                        <details class="item">
                            <summary>Arduino UNO + lector RC522</summary>
                            <p>El Arduino es el microcontrolador que coordina todo; el RC522 es el módulo que lee las tarjetas RFID a 13.56 MHz y entrega su identificador único (UID).</p>
                        </details>
                        <details class="item">
                            <summary>LCD I2C, servo, LEDs y buzzer</summary>
                            <p>El LCD muestra mensajes al usuario, el servo abre y cierra la puerta, y los LEDs y el buzzer indican con luz y sonido si el acceso fue permitido o denegado.</p>
                        </details>
                        <details class="item">
                            <summary>MariaDB / MySQL (base de datos)</summary>
                            <p>Almacena usuarios, tarjetas y el historial de accesos; es el núcleo donde se decide la autorización y se conserva toda la información del sistema.</p>
                        </details>
                        <details class="item">
                            <summary>PHP y Python (panel y puente)</summary>
                            <p>PHP da vida al panel web con el historial en tiempo real; Python actúa como puente entre el Arduino y la base de datos, y sincroniza las lecturas con la nube.</p>
                        </details>
                        <details class="item">
                            <summary>Tailscale e InfinityFree (despliegue)</summary>
                            <p>Tailscale conecta de forma segura la laptop con la base de datos remota, e InfinityFree publica el panel en internet para consultarlo desde cualquier lugar.</p>
                        </details>
                    </div>
                </section>
            </div>

            <div class="footer-bottom">
                <span>&copy; <?php echo date('Y'); ?> SIS-ACCESS · INGENIERÍA DE SISTEMAS</span>
                <span>ARDUINO UNO · RC522 · MARIADB · INFINITYFREE</span>
                <span class="live"><span class="footer-dot"></span>Hora local: <span id="reloj-footer">--:--:--</span></span>
            </div>
        </div>
    </footer>
    <script>
    (function () {
        const reloj = document.getElementById('reloj-footer');
        function tick() {
            if (reloj) reloj.textContent = new Date().toLocaleTimeString();
        }
        tick();
        setInterval(tick, 1000);

        const pie = document.getElementById('pie-sitio');
        if (pie && 'IntersectionObserver' in window) {
            const observador = new IntersectionObserver(function (entradas) {
                entradas.forEach(function (e) {
                    if (e.isIntersecting) {
                        pie.classList.add('footer-visible');
                        observador.disconnect();
                    }
                });
            }, { threshold: 0.15 });
            observador.observe(pie);
        } else if (pie) {
            pie.classList.add('footer-visible');
        }
    })();
    </script>
</body>
</html>
