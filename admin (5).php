<?php
session_start();

// ─── CONFIGURACIÓN DE BASE DE DATOS ───────────────────────────────────────────
$DB_HOST = 'sql311.infinityfree.com';
$DB_USER = 'if0_42002628';
$DB_PASS = '2Vz6C9M3t3';
$DB_NAME = 'if0_42002628_cuidemoselagua';

function getDB($host, $user, $pass, $name) {
    $conn = new mysqli($host, $user, $pass, $name);
    if ($conn->connect_error) return null;
    $conn->set_charset("utf8mb4");
    return $conn;
}

$conn = getDB($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);

// ─── PROTECCIÓN: SOLO ADMIN ────────────────────────────────────────────────────
if (!isset($_SESSION['uid']) || $_SESSION['rol'] !== 'admin') {
    header("Location: index.php");
    exit;
}

$msg = '';
$msg_tipo = '';

// ─── HELPERS ──────────────────────────────────────────────────────────────────
function e($str) { return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8'); }

// ─── ACCIONES CRUD ────────────────────────────────────────────────────────────
$accion = $_POST['accion'] ?? $_GET['accion'] ?? '';
$id     = (int)($_POST['id'] ?? $_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn) {
    switch ($accion) {

        // ── MENSAJES ──────────────────────────────────────────────────────────
        case 'marcar_leido':
            $stmt = $conn->prepare("UPDATE mensajes SET leido=1 WHERE id=?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $msg = "Mensaje marcado como leído."; $msg_tipo = 'ok';
            break;

        case 'eliminar_mensaje':
            $stmt = $conn->prepare("DELETE FROM mensajes WHERE id=?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $msg = "Mensaje eliminado."; $msg_tipo = 'ok';
            break;

        // ── FOTOS ─────────────────────────────────────────────────────────────
        case 'crear_foto':
            $titulo = trim($_POST['titulo'] ?? '');
            $desc   = trim($_POST['descripcion'] ?? '');
            $ruta   = trim($_POST['ruta'] ?? '');
            if ($titulo && $ruta) {
                $stmt = $conn->prepare("INSERT INTO fotos (titulo, descripcion, ruta) VALUES (?,?,?)");
                $stmt->bind_param("sss", $titulo, $desc, $ruta);
                $stmt->execute();
                $msg = "Foto agregada."; $msg_tipo = 'ok';
            } else { $msg = "Título y ruta son requeridos."; $msg_tipo = 'err'; }
            break;

        case 'editar_foto':
            $titulo = trim($_POST['titulo'] ?? '');
            $desc   = trim($_POST['descripcion'] ?? '');
            $ruta   = trim($_POST['ruta'] ?? '');
            $activa = (int)($_POST['activa'] ?? 1);
            if ($titulo && $ruta) {
                $stmt = $conn->prepare("UPDATE fotos SET titulo=?, descripcion=?, ruta=?, activa=? WHERE id=?");
                $stmt->bind_param("sssii", $titulo, $desc, $ruta, $activa, $id);
                $stmt->execute();
                $msg = "Foto actualizada."; $msg_tipo = 'ok';
            }
            break;

        case 'eliminar_foto':
            $stmt = $conn->prepare("DELETE FROM fotos WHERE id=?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $msg = "Foto eliminada."; $msg_tipo = 'ok';
            break;

        case 'aprobar_foto':
            $stmt = $conn->prepare("UPDATE fotos SET estado='aprobada', activa=1 WHERE id=?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $msg = "✅ Foto aprobada y publicada en la galería."; $msg_tipo = 'ok';
            break;

        case 'rechazar_foto':
            $stmt = $conn->prepare("UPDATE fotos SET estado='rechazada', activa=0 WHERE id=?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $msg = "Foto rechazada."; $msg_tipo = 'ok';
            break;

        // ── USUARIOS ──────────────────────────────────────────────────────────
        case 'crear_usuario':
            $nombre   = trim($_POST['nombre'] ?? '');
            $correo   = trim($_POST['correo'] ?? '');
            $pass     = $_POST['password'] ?? '';
            $rol      = in_array($_POST['rol'] ?? '', ['admin','usuario']) ? $_POST['rol'] : 'usuario';
            if ($nombre && $correo && $pass) {
                $hash = password_hash($pass, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO usuarios (nombre, correo, password, rol) VALUES (?,?,?,?)");
                $stmt->bind_param("ssss", $nombre, $correo, $hash, $rol);
                if ($stmt->execute()) { $msg = "Usuario creado."; $msg_tipo = 'ok'; }
                else { $msg = "El correo ya existe."; $msg_tipo = 'err'; }
            } else { $msg = "Todos los campos son requeridos."; $msg_tipo = 'err'; }
            break;

        case 'editar_usuario':
            $nombre = trim($_POST['nombre'] ?? '');
            $correo = trim($_POST['correo'] ?? '');
            $rol    = in_array($_POST['rol'] ?? '', ['admin','usuario']) ? $_POST['rol'] : 'usuario';
            $pass   = $_POST['password'] ?? '';
            if ($nombre && $correo) {
                if ($pass) {
                    $hash = password_hash($pass, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("UPDATE usuarios SET nombre=?, correo=?, password=?, rol=? WHERE id=?");
                    $stmt->bind_param("ssssi", $nombre, $correo, $hash, $rol, $id);
                } else {
                    $stmt = $conn->prepare("UPDATE usuarios SET nombre=?, correo=?, rol=? WHERE id=?");
                    $stmt->bind_param("sssi", $nombre, $correo, $rol, $id);
                }
                $stmt->execute();
                $msg = "Usuario actualizado."; $msg_tipo = 'ok';
            }
            break;

        case 'eliminar_usuario':
            if ($id !== (int)$_SESSION['uid']) {
                $stmt = $conn->prepare("DELETE FROM usuarios WHERE id=?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $msg = "Usuario eliminado."; $msg_tipo = 'ok';
            } else { $msg = "No puedes eliminarte a ti mismo."; $msg_tipo = 'err'; }
            break;
    }
}

// Acción GET: marcar leído
if ($_GET['accion'] ?? '' === 'marcar_leido' && $id && $conn) {
    $stmt = $conn->prepare("UPDATE mensajes SET leido=1 WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    header("Location: admin.php#mensajes");
    exit;
}

// ─── CARGAR DATOS ─────────────────────────────────────────────────────────────
$mensajes = $fotos_list = $usuarios_list = [];
$foto_editar = $usuario_editar = null;

if ($conn) {
    $mensajes      = $conn->query("SELECT * FROM mensajes ORDER BY creado_en DESC")->fetch_all(MYSQLI_ASSOC);
    $fotos_list    = $conn->query("SELECT * FROM fotos WHERE estado='aprobada' OR estado IS NULL ORDER BY creado_en DESC")->fetch_all(MYSQLI_ASSOC);
    $fotos_pendientes = $conn->query("SELECT * FROM fotos WHERE estado='pendiente' ORDER BY creado_en DESC")->fetch_all(MYSQLI_ASSOC);
    $usuarios_list = $conn->query("SELECT id, nombre, correo, rol, creado_en, reset_codigo, reset_expira FROM usuarios ORDER BY id")->fetch_all(MYSQLI_ASSOC);
}

// Editar foto
if (isset($_GET['editar_foto']) && $conn) {
    $eid = (int)$_GET['editar_foto'];
    $stmt = $conn->prepare("SELECT * FROM fotos WHERE id=?");
    $stmt->bind_param("i", $eid);
    $stmt->execute();
    $foto_editar = $stmt->get_result()->fetch_assoc();
}

// Editar usuario
if (isset($_GET['editar_usuario']) && $conn) {
    $eid = (int)$_GET['editar_usuario'];
    $stmt = $conn->prepare("SELECT * FROM usuarios WHERE id=?");
    $stmt->bind_param("i", $eid);
    $stmt->execute();
    $usuario_editar = $stmt->get_result()->fetch_assoc();
}

// Estadísticas
$total_msg    = count($mensajes);
$no_leidos    = array_filter($mensajes, fn($m) => !$m['leido']);
$total_fotos  = count($fotos_list);
$total_users  = count($usuarios_list);
$total_pendientes = isset($fotos_pendientes) ? count($fotos_pendientes) : 0;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin · Cuidemos el Agua</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg:         #04192e;
            --bg2:        #062a45;
            --bg3:        #0a3d62;
            --cyan:       #00d4ff;
            --cyan-soft:  rgba(0,212,255,0.1);
            --cyan-bord:  rgba(0,212,255,0.2);
            --texto:      #e8f4f8;
            --texto-soft: rgba(232,244,248,0.55);
            --glass:      rgba(255,255,255,0.04);
            --ok:         rgba(0,255,140,0.12);
            --ok-bord:    rgba(0,255,140,0.3);
            --ok-color:   #5affaa;
            --err:        rgba(255,80,80,0.12);
            --err-bord:   rgba(255,80,80,0.3);
            --err-color:  #ff8080;
            --warn:       rgba(255,200,0,0.12);
            --warn-bord:  rgba(255,200,0,0.3);
            --warn-color: #ffd000;
            --radius:     12px;
            --sidebar:    240px;
        }
        * { margin:0; padding:0; box-sizing:border-box; }
        html { scroll-behavior:smooth; }
        body {
            font-family: 'DM Sans', sans-serif;
            background: var(--bg);
            color: var(--texto);
            display: flex; min-height: 100vh;
        }

        /* ── SIDEBAR ── */
        .sidebar {
            width: var(--sidebar);
            background: var(--bg2);
            border-right: 1px solid var(--cyan-bord);
            position: fixed; top: 0; left: 0; bottom: 0;
            display: flex; flex-direction: column;
            padding: 0 0 24px;
            z-index: 50;
        }
        .sidebar-logo {
            padding: 24px 20px 20px;
            border-bottom: 1px solid var(--cyan-bord);
        }
        .sidebar-logo span {
            font-family: 'Playfair Display', serif;
            font-size: 1.05rem;
            color: var(--cyan);
            display: block;
        }
        .sidebar-logo small {
            font-size: .72rem;
            color: var(--texto-soft);
        }
        .sidebar nav { flex: 1; padding: 16px 12px; display: flex; flex-direction: column; gap: 4px; }
        .nav-item {
            display: flex; align-items: center; gap: 10px;
            padding: 10px 12px;
            border-radius: 8px;
            text-decoration: none;
            color: var(--texto-soft);
            font-size: .88rem;
            transition: all .2s;
        }
        .nav-item:hover  { background: var(--cyan-soft); color: var(--cyan); }
        .nav-item.active { background: var(--cyan-soft); color: var(--cyan); font-weight: 500; }
        .nav-icon { font-size: 1rem; min-width: 20px; text-align:center; }
        .badge {
            margin-left: auto;
            background: #ff4d4d;
            color: #fff;
            font-size: .65rem;
            font-weight: 700;
            padding: 2px 6px;
            border-radius: 10px;
        }
        .sidebar-footer {
            padding: 0 12px;
            border-top: 1px solid var(--cyan-bord);
            padding-top: 16px;
            margin-top: 8px;
        }
        .sidebar-footer a {
            display: flex; align-items: center; gap: 10px;
            padding: 9px 12px;
            border-radius: 8px;
            text-decoration: none;
            color: var(--texto-soft);
            font-size: .85rem;
            transition: all .2s;
        }
        .sidebar-footer a:hover { color: var(--err-color); background: var(--err); }

        /* ── MAIN ── */
        .main {
            margin-left: var(--sidebar);
            flex: 1;
            min-height: 100vh;
        }

        .topbar {
            position: sticky; top: 0; z-index: 40;
            background: rgba(4,25,46,0.9);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid var(--cyan-bord);
            padding: 0 32px;
            height: 56px;
            display: flex; align-items: center; justify-content: space-between;
        }
        .topbar-title {
            font-size: .95rem;
            font-weight: 500;
            color: var(--texto);
        }
        .topbar-user {
            display: flex; align-items: center; gap: 10px;
            font-size: .82rem;
            color: var(--texto-soft);
        }
        .avatar {
            width: 30px; height: 30px;
            background: var(--cyan-soft);
            border: 1px solid var(--cyan-bord);
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: .75rem;
            color: var(--cyan);
            font-weight: 600;
        }

        /* ── CONTENT ── */
        .content { padding: 32px; max-width: 1100px; }

        /* ── STATS ROW ── */
        .stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 40px; }
        .stat-card {
            background: var(--glass);
            border: 1px solid var(--cyan-bord);
            border-radius: var(--radius);
            padding: 20px;
        }
        .stat-num {
            font-family: 'Playfair Display', serif;
            font-size: 2.2rem;
            color: var(--cyan);
            line-height: 1;
        }
        .stat-label { font-size: .8rem; color: var(--texto-soft); margin-top: 4px; }

        /* ── SECCIÓN ── */
        .admin-section {
            margin-bottom: 56px;
            scroll-margin-top: 72px;
        }
        .section-head {
            display: flex; align-items: center; justify-content: space-between;
            margin-bottom: 20px;
        }
        .section-head h2 {
            font-family: 'Playfair Display', serif;
            font-size: 1.4rem;
            color: #fff;
        }

        /* ── TABLA ── */
        .tabla-wrap { overflow-x: auto; }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        thead tr {
            background: var(--bg2);
            border-bottom: 1px solid var(--cyan-bord);
        }
        th {
            padding: 11px 14px;
            text-align: left;
            font-size: .78rem;
            font-weight: 500;
            color: var(--texto-soft);
            letter-spacing: .05em;
            text-transform: uppercase;
        }
        tbody tr {
            border-bottom: 1px solid rgba(255,255,255,0.04);
            transition: background .15s;
        }
        tbody tr:hover { background: var(--glass); }
        td { padding: 12px 14px; font-size: .88rem; vertical-align: middle; }

        .badge-rol {
            padding: 3px 10px;
            border-radius: 20px;
            font-size: .72rem;
            font-weight: 600;
        }
        .rol-admin   { background: rgba(0,212,255,.15); color: var(--cyan); border: 1px solid var(--cyan-bord); }
        .rol-usuario { background: var(--glass); color: var(--texto-soft); border: 1px solid rgba(255,255,255,0.1); }

        .badge-leido {
            padding: 3px 10px;
            border-radius: 20px;
            font-size: .72rem;
        }
        .leido-si  { background: var(--ok);  color: var(--ok-color);   border: 1px solid var(--ok-bord); }
        .leido-no  { background: var(--warn); color: var(--warn-color); border: 1px solid var(--warn-bord); }

        /* ── ACCIONES ── */
        .accs { display: flex; gap: 6px; flex-wrap: wrap; }
        .btn {
            padding: 5px 12px;
            border-radius: 6px;
            border: none;
            font-size: .78rem;
            font-weight: 500;
            cursor: pointer;
            font-family: 'DM Sans', sans-serif;
            text-decoration: none;
            display: inline-flex; align-items: center; gap: 4px;
            transition: all .2s;
        }
        .btn-cyan  { background: var(--cyan-soft); color: var(--cyan); border: 1px solid var(--cyan-bord); }
        .btn-cyan:hover  { background: var(--cyan); color: var(--bg); }
        .btn-red   { background: var(--err); color: var(--err-color); border: 1px solid var(--err-bord); }
        .btn-red:hover   { background: var(--err-color); color: #fff; }
        .btn-green { background: var(--ok); color: var(--ok-color); border: 1px solid var(--ok-bord); }
        .btn-green:hover { background: var(--ok-color); color: var(--bg); }

        /* ── FORMULARIO ── */
        .form-panel {
            background: var(--glass);
            border: 1px solid var(--cyan-bord);
            border-radius: var(--radius);
            padding: 24px;
            margin-bottom: 24px;
        }
        .form-panel h3 {
            font-size: 1rem;
            font-weight: 500;
            margin-bottom: 18px;
            color: var(--cyan);
        }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .form-grid .full { grid-column: 1/-1; }
        .fgroup label { display: block; font-size: .76rem; color: var(--texto-soft); margin-bottom: 5px; font-weight: 500; }
        .fgroup input, .fgroup textarea, .fgroup select {
            width: 100%;
            background: rgba(255,255,255,0.04);
            border: 1px solid var(--cyan-bord);
            border-radius: 7px;
            padding: 9px 12px;
            color: var(--texto);
            font-family: 'DM Sans', sans-serif;
            font-size: .88rem;
            outline: none;
            transition: border-color .2s;
        }
        .fgroup input:focus, .fgroup textarea:focus, .fgroup select:focus {
            border-color: var(--cyan);
        }
        .fgroup textarea { resize: vertical; min-height: 80px; }
        .fgroup select option { background: var(--bg2); }
        .form-actions { display: flex; gap: 10px; margin-top: 16px; }
        .btn-save {
            background: var(--cyan);
            color: var(--bg);
            border: none;
            padding: 10px 24px;
            border-radius: 30px;
            font-weight: 600;
            font-size: .88rem;
            cursor: pointer;
            font-family: 'DM Sans', sans-serif;
            transition: all .2s;
        }
        .btn-save:hover { background: #fff; }
        .btn-cancel {
            background: var(--glass);
            color: var(--texto-soft);
            border: 1px solid var(--cyan-bord);
            padding: 10px 20px;
            border-radius: 30px;
            font-size: .88rem;
            text-decoration: none;
            transition: all .2s;
        }

        /* ── PENDIENTES ── */
        .pendientes-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 16px;
            margin-bottom: 28px;
        }
        .pendiente-card {
            background: var(--warn);
            border: 1px solid var(--warn-bord);
            border-radius: var(--radius);
            overflow: hidden;
        }
        .pendiente-card img {
            width: 100%; aspect-ratio: 16/9;
            object-fit: cover; display: block;
        }
        .pendiente-info { padding: 16px; }
        .pendiente-info h4 { font-size: .95rem; color: #fff; margin-bottom: 4px; }
        .pendiente-info .meta { font-size: .75rem; color: var(--texto-soft); margin-bottom: 8px; }
        .pendiente-info .desc { font-size: .82rem; color: var(--texto-soft); margin-bottom: 14px; line-height:1.5; }
        .pendiente-info .url-text {
            font-size: .72rem; color: var(--texto-soft);
            word-break: break-all; margin-bottom: 12px;
            background: rgba(0,0,0,.2); padding: 6px 8px; border-radius: 6px;
        }
        .pendiente-actions { display: flex; gap: 8px; }

        /* ── FOTO THUMB ── */
        .foto-thumb { width: 56px; height: 40px; object-fit: cover; border-radius: 6px; border: 1px solid var(--cyan-bord); }

        /* ── ALERTA ── */
        .alert { padding: 11px 16px; border-radius: 8px; font-size: .88rem; margin-bottom: 20px; }
        .alert-ok  { background: var(--ok);  border: 1px solid var(--ok-bord);  color: var(--ok-color); }
        .alert-err { background: var(--err); border: 1px solid var(--err-bord); color: var(--err-color); }

        /* ── MENSAJE TEXTO ── */
        .msg-texto { max-width: 300px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: var(--texto-soft); }

        @media(max-width:900px) {
            .stats { grid-template-columns: 1fr 1fr; }
            .form-grid { grid-template-columns: 1fr; }
            .form-grid .full { grid-column: 1; }
        }
    </style>
</head>
<body>

<!-- ─── SIDEBAR ───────────────────────────────────────────────────────────── -->
<aside class="sidebar">
    <div class="sidebar-logo">
        <span>💧 Cuidemos el Agua</span>
        <small>Panel de administración</small>
    </div>
    <nav>
        <a href="#dashboard" class="nav-item active">
            <span class="nav-icon">📊</span> Dashboard
        </a>
        <a href="#mensajes" class="nav-item">
            <span class="nav-icon">📩</span> Mensajes
            <?php if (count($no_leidos) > 0): ?>
                <span class="badge"><?= count($no_leidos) ?></span>
            <?php endif; ?>
        </a>
        <a href="#fotos" class="nav-item">
            <span class="nav-icon">🖼️</span> Galería / Fotos
            <?php if ($total_pendientes > 0): ?>
                <span class="badge"><?= $total_pendientes ?></span>
            <?php endif; ?>
        </a>
        <a href="#usuarios" class="nav-item">
            <span class="nav-icon">👥</span> Usuarios
        </a>
        <a href="index.php" class="nav-item" target="_blank">
            <span class="nav-icon">🌐</span> Ver sitio
        </a>
    </nav>
    <div class="sidebar-footer">
        <a href="index.php?logout=1">
            <span>🚪</span> Cerrar sesión
        </a>
    </div>
</aside>

<!-- ─── MAIN ──────────────────────────────────────────────────────────────── -->
<main class="main">
    <div class="topbar">
        <div class="topbar-title">Panel de Administrador</div>
        <div class="topbar-user">
            <?php if ($total_pendientes > 0): ?>
            <a href="#fotos" style="position:relative;text-decoration:none;display:flex;align-items:center" title="Fotos pendientes de revisión">
                <span style="font-size:1.3rem">🔔</span>
                <span style="
                    position:absolute;top:-4px;right:-6px;
                    background:#ff4d4d;color:#fff;
                    font-size:.6rem;font-weight:800;
                    padding:2px 5px;border-radius:10px;
                    min-width:16px;text-align:center;
                    border:2px solid #04192e;
                "><?= $total_pendientes ?></span>
            </a>
            <?php endif; ?>
            <div class="avatar"><?= strtoupper(substr($_SESSION['nombre'], 0, 1)) ?></div>
            <?= e($_SESSION['nombre']) ?> · Admin
        </div>
    </div>

    <div class="content">

        <!-- ─ ALERTA GLOBAL ─ -->
        <?php if ($msg): ?>
            <div class="alert alert-<?= $msg_tipo === 'ok' ? 'ok' : 'err' ?>">
                <?= $msg_tipo === 'ok' ? '✅' : '❌' ?> <?= e($msg) ?>
            </div>
        <?php endif; ?>

        <!-- ─── DASHBOARD ─────────────────────────────────────────────────── -->
        <div id="dashboard" class="admin-section">
            <div class="section-head">
                <h2>Dashboard</h2>
            </div>
            <div class="stats">
                <div class="stat-card">
                    <div class="stat-num"><?= $total_msg ?></div>
                    <div class="stat-label">Mensajes totales</div>
                </div>
                <div class="stat-card">
                    <div class="stat-num" style="color:#ffd000"><?= count($no_leidos) ?></div>
                    <div class="stat-label">Sin leer</div>
                </div>
                <div class="stat-card">
                    <div class="stat-num"><?= $total_fotos ?></div>
                    <div class="stat-label">Fotos en galería</div>
                </div>
                <div class="stat-card">
                    <div class="stat-num" style="color:<?= $total_pendientes > 0 ? '#ffd000' : 'var(--cyan)' ?>"><?= $total_pendientes ?></div>
                    <div class="stat-label">Fotos por revisar</div>
                </div>
                <div class="stat-card">
                    <div class="stat-num"><?= $total_users ?></div>
                    <div class="stat-label">Usuarios registrados</div>
                </div>
            </div>
        </div>

        <!-- ─── MENSAJES ──────────────────────────────────────────────────── -->
        <div id="mensajes" class="admin-section">
            <div class="section-head">
                <h2>📩 Mensajes de contacto</h2>
            </div>

            <?php if (empty($mensajes)): ?>
                <p style="color:var(--texto-soft);text-align:center;padding:40px">No hay mensajes aún.</p>
            <?php else: ?>
            <div class="tabla-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Nombre</th>
                            <th>Correo</th>
                            <th>Mensaje</th>
                            <th>Estado</th>
                            <th>Fecha</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($mensajes as $m): ?>
                        <tr>
                            <td style="color:var(--texto-soft)"><?= $m['id'] ?></td>
                            <td><?= e($m['nombre']) ?></td>
                            <td style="color:var(--cyan)"><?= e($m['correo']) ?></td>
                            <td><div class="msg-texto"><?= e($m['mensaje']) ?></div></td>
                            <td>
                                <span class="badge-leido <?= $m['leido'] ? 'leido-si' : 'leido-no' ?>">
                                    <?= $m['leido'] ? '✓ Leído' : '● Nuevo' ?>
                                </span>
                            </td>
                            <td style="color:var(--texto-soft);font-size:.78rem"><?= date('d/m/Y H:i', strtotime($m['creado_en'])) ?></td>
                            <td>
                                <div class="accs">
                                    <?php if (!$m['leido']): ?>
                                    <form method="POST">
                                        <input type="hidden" name="accion" value="marcar_leido">
                                        <input type="hidden" name="id" value="<?= $m['id'] ?>">
                                        <button type="submit" class="btn btn-green">✓ Leer</button>
                                    </form>
                                    <?php endif; ?>
                                    <form method="POST" onsubmit="return confirm('¿Eliminar mensaje?')">
                                        <input type="hidden" name="accion" value="eliminar_mensaje">
                                        <input type="hidden" name="id" value="<?= $m['id'] ?>">
                                        <button type="submit" class="btn btn-red">🗑</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>

        <!-- ─── FOTOS ─────────────────────────────────────────────────────── -->
        <div id="fotos" class="admin-section">
            <div class="section-head">
                <h2>🖼️ Galería de fotos</h2>
            </div>

            <!-- ── SOLICITUDES PENDIENTES ── -->
            <?php if (!empty($fotos_pendientes)): ?>
            <div style="margin-bottom:28px">
                <div style="display:flex;align-items:center;gap:12px;margin-bottom:16px">
                    <h3 style="font-size:1rem;color:var(--warn-color)">⏳ Solicitudes de la comunidad por revisar</h3>
                    <span class="badge" style="position:static;background:rgba(255,200,0,.2);color:#ffd000;border:1px solid rgba(255,200,0,.4);font-size:.72rem;padding:3px 10px;border-radius:20px"><?= count($fotos_pendientes) ?></span>
                </div>
                <div class="pendientes-grid">
                    <?php foreach ($fotos_pendientes as $p): ?>
                    <div class="pendiente-card">
                        <img src="<?= e($p['ruta']) ?>"
                             alt="<?= e($p['titulo']) ?>"
                             onerror="this.src='https://images.unsplash.com/photo-1502082553048-f009c37129b9?w=400'">
                        <div class="pendiente-info">
                            <h4><?= e($p['titulo']) ?></h4>
                            <div class="meta">
                                👤 <?= e($p['propuesto_por'] ?? 'Usuario') ?> ·
                                📅 <?= date('d/m/Y H:i', strtotime($p['creado_en'])) ?>
                            </div>
                            <?php if ($p['descripcion']): ?>
                                <div class="desc"><?= e($p['descripcion']) ?></div>
                            <?php endif; ?>
                            <div class="url-text">🔗 <?= e($p['ruta']) ?></div>
                            <div class="pendiente-actions">
                                <form method="POST">
                                    <input type="hidden" name="accion" value="aprobar_foto">
                                    <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                    <button type="submit" class="btn btn-green">✅ Aprobar</button>
                                </form>
                                <form method="POST" onsubmit="return confirm('¿Rechazar esta foto?')">
                                    <input type="hidden" name="accion" value="rechazar_foto">
                                    <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                    <button type="submit" class="btn btn-red">❌ Rechazar</button>
                                </form>
                                <form method="POST" onsubmit="return confirm('¿Eliminar esta solicitud?')">
                                    <input type="hidden" name="accion" value="eliminar_foto">
                                    <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                    <button type="submit" class="btn btn-red" title="Eliminar">🗑</button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php else: ?>
                <p style="color:var(--texto-soft);font-size:.85rem;margin-bottom:20px">✅ No hay fotos pendientes de revisión.</p>
            <?php endif; ?>

            <!-- Formulario crear / editar foto -->
            <div class="form-panel">
                <h3><?= $foto_editar ? '✏️ Editar foto' : '➕ Agregar nueva foto' ?></h3>
                <form method="POST" action="#fotos">
                    <?php if ($foto_editar): ?>
                        <input type="hidden" name="accion" value="editar_foto">
                        <input type="hidden" name="id" value="<?= $foto_editar['id'] ?>">
                    <?php else: ?>
                        <input type="hidden" name="accion" value="crear_foto">
                    <?php endif; ?>
                    <div class="form-grid">
                        <div class="fgroup">
                            <label>Título *</label>
                            <input type="text" name="titulo" placeholder="Ej: Río limpio 2026"
                                   value="<?= e($foto_editar['titulo'] ?? '') ?>" required>
                        </div>
                        <div class="fgroup">
                            <label>Ruta / URL de la imagen *</label>
                            <input type="text" name="ruta" placeholder="fotos/mi-foto.jpg  o  https://..."
                                   value="<?= e($foto_editar['ruta'] ?? '') ?>" required>
                        </div>
                        <div class="fgroup full">
                            <label>Descripción</label>
                            <textarea name="descripcion" placeholder="Descripción opcional"><?= e($foto_editar['descripcion'] ?? '') ?></textarea>
                        </div>
                        <?php if ($foto_editar): ?>
                        <div class="fgroup">
                            <label>Estado</label>
                            <select name="activa">
                                <option value="1" <?= $foto_editar['activa'] ? 'selected' : '' ?>>Activa (visible)</option>
                                <option value="0" <?= !$foto_editar['activa'] ? 'selected' : '' ?>>Oculta</option>
                            </select>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn-save"><?= $foto_editar ? 'Guardar cambios' : 'Agregar foto' ?></button>
                        <?php if ($foto_editar): ?>
                            <a href="admin.php#fotos" class="btn-cancel">Cancelar</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- Lista de fotos -->
            <?php if (empty($fotos_list)): ?>
                <p style="color:var(--texto-soft);text-align:center;padding:30px">No hay fotos aún.</p>
            <?php else: ?>
            <div class="tabla-wrap">
                <table>
                    <thead>
                        <tr><th>Vista</th><th>Título</th><th>Ruta</th><th>Estado</th><th>Fecha</th><th>Acciones</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($fotos_list as $f): ?>
                        <tr>
                            <td>
                                <img class="foto-thumb"
                                     src="<?= e($f['ruta']) ?>"
                                     alt=""
                                     onerror="this.src='https://images.unsplash.com/photo-1502082553048-f009c37129b9?w=80'">
                            </td>
                            <td><?= e($f['titulo']) ?></td>
                            <td style="color:var(--texto-soft);font-size:.78rem;max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                                <?= e($f['ruta']) ?>
                            </td>
                            <td>
                                <span class="badge-leido <?= $f['activa'] ? 'leido-si' : 'leido-no' ?>">
                                    <?= $f['activa'] ? 'Activa' : 'Oculta' ?>
                                </span>
                            </td>
                            <td style="color:var(--texto-soft);font-size:.78rem"><?= date('d/m/Y', strtotime($f['creado_en'])) ?></td>
                            <td>
                                <div class="accs">
                                    <a href="admin.php?editar_foto=<?= $f['id'] ?>#fotos" class="btn btn-cyan">✏️ Editar</a>
                                    <form method="POST" onsubmit="return confirm('¿Eliminar foto?')">
                                        <input type="hidden" name="accion" value="eliminar_foto">
                                        <input type="hidden" name="id" value="<?= $f['id'] ?>">
                                        <button type="submit" class="btn btn-red">🗑</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>

        <!-- ─── USUARIOS ──────────────────────────────────────────────────── -->
        <div id="usuarios" class="admin-section">
            <div class="section-head">
                <h2>👥 Usuarios</h2>
            </div>

            <!-- Formulario crear / editar usuario -->
            <div class="form-panel">
                <h3><?= $usuario_editar ? '✏️ Editar usuario' : '➕ Crear nuevo usuario' ?></h3>
                <form method="POST" action="#usuarios">
                    <?php if ($usuario_editar): ?>
                        <input type="hidden" name="accion" value="editar_usuario">
                        <input type="hidden" name="id" value="<?= $usuario_editar['id'] ?>">
                    <?php else: ?>
                        <input type="hidden" name="accion" value="crear_usuario">
                    <?php endif; ?>
                    <div class="form-grid">
                        <div class="fgroup">
                            <label>Nombre *</label>
                            <input type="text" name="nombre" placeholder="Nombre completo"
                                   value="<?= e($usuario_editar['nombre'] ?? '') ?>" required>
                        </div>
                        <div class="fgroup">
                            <label>Correo *</label>
                            <input type="email" name="correo" placeholder="correo@ejemplo.com"
                                   value="<?= e($usuario_editar['correo'] ?? '') ?>" required>
                        </div>
                        <div class="fgroup">
                            <label>Contraseña <?= $usuario_editar ? '(dejar vacío para no cambiar)' : '*' ?></label>
                            <input type="password" name="password" placeholder="••••••••" <?= $usuario_editar ? '' : 'required minlength="6"' ?>>
                        </div>
                        <div class="fgroup">
                            <label>Rol *</label>
                            <select name="rol">
                                <option value="usuario" <?= ($usuario_editar['rol'] ?? '') === 'usuario' ? 'selected' : '' ?>>Usuario</option>
                                <option value="admin"   <?= ($usuario_editar['rol'] ?? '') === 'admin'   ? 'selected' : '' ?>>Administrador</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn-save"><?= $usuario_editar ? 'Guardar cambios' : 'Crear usuario' ?></button>
                        <?php if ($usuario_editar): ?>
                            <a href="admin.php#usuarios" class="btn-cancel">Cancelar</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- Solicitudes de recuperación de contraseña -->
            <?php
            $solicitudes_reset = array_filter($usuarios_list, function($u){
                if (empty($u['reset_codigo']) || empty($u['reset_expira'])) return false;
                return strtotime($u['reset_expira']) > time();
            });
            ?>
            <?php if (!empty($solicitudes_reset)): ?>
            <div style="margin-bottom:28px">
                <h3 style="font-size:1rem;color:#ffd000;margin-bottom:14px">🔑 Solicitudes de recuperación de contraseña</h3>
                <div class="tabla-wrap">
                    <table>
                        <thead><tr><th>Usuario</th><th>Correo</th><th>Código</th><th>Vence</th></tr></thead>
                        <tbody>
                        <?php foreach ($solicitudes_reset as $sr): ?>
                            <tr>
                                <td><?= e($sr['nombre']) ?></td>
                                <td style="color:var(--cyan)"><?= e($sr['correo']) ?></td>
                                <td><span style="background:rgba(255,200,0,.15);border:1px solid rgba(255,200,0,.4);color:#ffd000;padding:3px 12px;border-radius:6px;font-weight:700;letter-spacing:.05em"><?= e($sr['reset_codigo']) ?></span></td>
                                <td style="color:var(--texto-soft);font-size:.78rem"><?= date('d/m H:i', strtotime($sr['reset_expira'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p style="font-size:.78rem;color:var(--texto-soft);margin-top:10px">Comparte este código con el usuario para que pueda crear su nueva contraseña desde "¿Olvidaste tu contraseña?" en la página principal. Vence en 1 hora.</p>
            </div>
            <?php endif; ?>

            <!-- Lista de usuarios -->
            <div class="tabla-wrap">
                <table>
                    <thead>
                        <tr><th>#</th><th>Nombre</th><th>Correo</th><th>Rol</th><th>Registro</th><th>Acciones</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($usuarios_list as $u): ?>
                        <tr>
                            <td style="color:var(--texto-soft)"><?= $u['id'] ?></td>
                            <td><?= e($u['nombre']) ?></td>
                            <td style="color:var(--cyan)"><?= e($u['correo']) ?></td>
                            <td>
                                <span class="badge-rol rol-<?= $u['rol'] ?>">
                                    <?= $u['rol'] === 'admin' ? '⚙️ Admin' : '👤 Usuario' ?>
                                </span>
                            </td>
                            <td style="color:var(--texto-soft);font-size:.78rem"><?= date('d/m/Y', strtotime($u['creado_en'])) ?></td>
                            <td>
                                <div class="accs">
                                    <a href="admin.php?editar_usuario=<?= $u['id'] ?>#usuarios" class="btn btn-cyan">✏️</a>
                                    <?php if ($u['id'] !== (int)$_SESSION['uid']): ?>
                                    <form method="POST" onsubmit="return confirm('¿Eliminar usuario <?= e($u['nombre']) ?>?')">
                                        <input type="hidden" name="accion" value="eliminar_usuario">
                                        <input type="hidden" name="id" value="<?= $u['id'] ?>">
                                        <button type="submit" class="btn btn-red">🗑</button>
                                    </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div><!-- /content -->
</main>

</body>
</html>