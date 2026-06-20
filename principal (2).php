<?php
session_start();
 
// ─── CONFIGURACIÓN DE BASE DE DATOS ───────────────────────────────────────────
$DB_HOST = 'localhost';
$DB_USER = 'tu_usuario';       // ← Cambia esto
$DB_PASS = 'tu_contraseña';    // ← Cambia esto
$DB_NAME = 'cuidemos_el_agua'; // ← Cambia esto
 
function getDB($host, $user, $pass, $name) {
    $conn = new mysqli($host, $user, $pass, $name);
    if ($conn->connect_error) return null;
    $conn->set_charset("utf8mb4");
    return $conn;
}
 
$conn = getDB($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
 
// ─── MENSAJES DE ESTADO ────────────────────────────────────────────────────────
$msg_contacto = '';
$msg_login    = '';
 
// ─── ACCIÓN: LOGIN ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion']) && $_POST['accion'] === 'login') {
    $correo   = trim($_POST['correo_login'] ?? '');
    $password = $_POST['password_login'] ?? '';
 
    if ($conn && $correo && $password) {
        $stmt = $conn->prepare("SELECT id, nombre, password, rol FROM usuarios WHERE correo = ? LIMIT 1");
        $stmt->bind_param("s", $correo);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
 
        if ($res && password_verify($password, $res['password'])) {
            $_SESSION['uid']    = $res['id'];
            $_SESSION['nombre'] = $res['nombre'];
            $_SESSION['rol']    = $res['rol'];
            if ($res['rol'] === 'admin') {
                header("Location: admin.php");
                exit;
            }
            header("Location: principal.php#inicio");
            exit;
        } else {
            $msg_login = 'Correo o contraseña incorrectos.';
        }
    } else {
        $msg_login = 'Completa todos los campos.';
    }
}
 
// ─── ACCIÓN: LOGOUT ────────────────────────────────────────────────────────────
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: principal.php");
    exit;
}
 
// ─── ACCIÓN: REGISTRO DE USUARIO ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion']) && $_POST['accion'] === 'registro') {
    $nombre   = trim($_POST['reg_nombre'] ?? '');
    $correo   = trim($_POST['reg_correo'] ?? '');
    $password = $_POST['reg_password'] ?? '';
 
    if ($conn && $nombre && $correo && $password) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("INSERT INTO usuarios (nombre, correo, password, rol) VALUES (?, ?, ?, 'usuario')");
        $stmt->bind_param("sss", $nombre, $correo, $hash);
        if ($stmt->execute()) {
            $_SESSION['uid']    = $conn->insert_id;
            $_SESSION['nombre'] = $nombre;
            $_SESSION['rol']    = 'usuario';
            header("Location: principal.php#inicio");
            exit;
        } else {
            $msg_login = 'El correo ya está registrado.';
        }
        $stmt->close();
    } else {
        $msg_login = 'Completa todos los campos del registro.';
    }
}
 
// ─── ACCIÓN: CONTACTO ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion']) && $_POST['accion'] === 'contacto') {
    $nombre  = trim($_POST['nombre'] ?? '');
    $correo  = trim($_POST['correo'] ?? '');
    $mensaje = trim($_POST['mensaje'] ?? '');
 
    if ($conn && $nombre && $correo && $mensaje) {
        $stmt = $conn->prepare("INSERT INTO mensajes (nombre, correo, mensaje) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $nombre, $correo, $mensaje);
        if ($stmt->execute()) {
            $msg_contacto = 'success';
        } else {
            $msg_contacto = 'error';
        }
        $stmt->close();
    } else {
        $msg_contacto = 'campos';
    }
}
 
// ─── CARGAR FOTOS ACTIVAS ──────────────────────────────────────────────────────
$fotos = [];
if ($conn) {
    $res = $conn->query("SELECT * FROM fotos WHERE activa = 1 ORDER BY creado_en DESC");
    if ($res) $fotos = $res->fetch_all(MYSQLI_ASSOC);
}
 
// ─── MENSAJES DEL USUARIO LOGUEADO ────────────────────────────────────────────
$mis_mensajes = [];
if ($conn && isset($_SESSION['uid'])) {
    $stmt = $conn->prepare("SELECT * FROM mensajes WHERE correo = (SELECT correo FROM usuarios WHERE id = ?) ORDER BY creado_en DESC");
    $stmt->bind_param("i", $_SESSION['uid']);
    $stmt->execute();
    $mis_mensajes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}
 
$logueado = isset($_SESSION['uid']);
$es_admin  = $logueado && $_SESSION['rol'] === 'admin';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cuidemos el Agua — Vega de San Marcos</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
    <style>
        :root {
            --azul-deep:  #04192e;
            --azul-dark:  #062a45;
            --azul-mid:   #0a3d62;
            --azul-vivo:  #0099cc;
            --cyan:       #00d4ff;
            --cyan-soft:  rgba(0,212,255,0.12);
            --texto:      #e8f4f8;
            --texto-soft: rgba(232,244,248,0.65);
            --glass:      rgba(255,255,255,0.05);
            --glass-bord: rgba(0,212,255,0.18);
            --radius:     14px;
        }
 
        * { margin:0; padding:0; box-sizing:border-box; }
 
        html { scroll-behavior: smooth; }
 
        body {
            font-family: 'DM Sans', sans-serif;
            background: var(--azul-deep);
            color: var(--texto);
            min-height: 100vh;
            overflow-x: hidden;
        }
 
        /* ── HEADER ── */
        header {
            position: sticky;
            top: 0;
            z-index: 100;
            background: rgba(4,25,46,0.92);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid var(--glass-bord);
            padding: 0 5%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            height: 64px;
        }
 
        .logo {
            font-family: 'Playfair Display', serif;
            font-size: 1.25rem;
            color: var(--cyan);
            display: flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }
 
        nav { display: flex; gap: 6px; align-items: center; }
 
        nav a {
            color: var(--texto-soft);
            text-decoration: none;
            font-size: 0.875rem;
            font-weight: 400;
            padding: 6px 14px;
            border-radius: 20px;
            transition: all .25s;
        }
        nav a:hover { color: var(--cyan); background: var(--cyan-soft); }
 
        .btn-login {
            background: var(--cyan-soft);
            border: 1px solid var(--glass-bord);
            color: var(--cyan) !important;
            font-weight: 500 !important;
        }
        .btn-login:hover { background: var(--cyan) !important; color: var(--azul-deep) !important; }
 
        .btn-admin {
            background: var(--cyan);
            color: var(--azul-deep) !important;
            font-weight: 600 !important;
            font-size: 0.8rem !important;
        }
 
        .user-tag {
            font-size: 0.78rem;
            color: var(--texto-soft);
            padding: 4px 10px;
            background: var(--glass);
            border-radius: 20px;
            border: 1px solid var(--glass-bord);
        }
 
        /* ── HERO ── */
        .hero {
            position: relative;
            min-height: 88vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 60px 5%;
            overflow: hidden;
        }
 
        .hero-bg {
            position: absolute; inset: 0;
            background:
                radial-gradient(ellipse 80% 60% at 50% 60%, rgba(0,153,204,0.18) 0%, transparent 70%),
                linear-gradient(180deg, var(--azul-deep) 0%, var(--azul-dark) 100%);
        }
 
        .hero-rings {
            position: absolute; inset: 0;
            display: flex; align-items: center; justify-content: center;
            pointer-events: none;
        }
        .ring {
            position: absolute;
            border-radius: 50%;
            border: 1px solid rgba(0,212,255,0.08);
            animation: pulseRing 6s ease-in-out infinite;
        }
        .ring:nth-child(1) { width:300px; height:300px; animation-delay:0s; }
        .ring:nth-child(2) { width:500px; height:500px; animation-delay:1.5s; }
        .ring:nth-child(3) { width:700px; height:700px; animation-delay:3s; }
        @keyframes pulseRing {
            0%,100% { opacity:.4; transform: scale(1); }
            50%      { opacity:.1; transform: scale(1.04); }
        }
 
        .hero-content { position: relative; z-index: 2; max-width: 720px; }
 
        .hero-tag {
            display: inline-block;
            background: var(--cyan-soft);
            border: 1px solid var(--glass-bord);
            color: var(--cyan);
            font-size: 0.75rem;
            font-weight: 500;
            letter-spacing: .12em;
            text-transform: uppercase;
            padding: 6px 18px;
            border-radius: 20px;
            margin-bottom: 28px;
        }
 
        .hero h1 {
            font-family: 'Playfair Display', serif;
            font-size: clamp(2.8rem, 7vw, 5rem);
            font-weight: 800;
            line-height: 1.08;
            color: #fff;
            margin-bottom: 20px;
        }
 
        .hero h1 span { color: var(--cyan); }
 
        .hero p {
            font-size: 1.1rem;
            color: var(--texto-soft);
            max-width: 500px;
            margin: 0 auto 36px;
            line-height: 1.7;
        }
 
        .hero-btns { display: flex; gap: 14px; justify-content: center; flex-wrap: wrap; }
 
        .btn-primary {
            background: var(--cyan);
            color: var(--azul-deep);
            font-weight: 600;
            padding: 13px 32px;
            border-radius: 30px;
            text-decoration: none;
            font-size: .9rem;
            transition: all .25s;
        }
        .btn-primary:hover { background: #fff; transform: translateY(-2px); }
 
        .btn-ghost {
            background: transparent;
            border: 1px solid var(--glass-bord);
            color: var(--texto-soft);
            padding: 13px 32px;
            border-radius: 30px;
            text-decoration: none;
            font-size: .9rem;
            transition: all .25s;
        }
        .btn-ghost:hover { border-color: var(--cyan); color: var(--cyan); }
 
        /* ── SECCIÓN BASE ── */
        .section {
            padding: 80px 5%;
            max-width: 1200px;
            margin: 0 auto;
        }
 
        .section-label {
            font-size: 0.72rem;
            font-weight: 500;
            letter-spacing: .15em;
            text-transform: uppercase;
            color: var(--cyan);
            margin-bottom: 12px;
        }
 
        .section-title {
            font-family: 'Playfair Display', serif;
            font-size: clamp(1.8rem, 3.5vw, 2.6rem);
            font-weight: 600;
            color: #fff;
            margin-bottom: 40px;
        }
 
        /* ── CARDS ── */
        .cards { display: grid; gap: 20px; }
        .cards-3 { grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); }
 
        .card {
            background: var(--glass);
            border: 1px solid var(--glass-bord);
            border-radius: var(--radius);
            padding: 28px;
            transition: all .3s;
        }
        .card:hover { background: rgba(0,212,255,0.07); border-color: rgba(0,212,255,0.3); transform: translateY(-3px); }
 
        .card-icon { font-size: 2rem; margin-bottom: 14px; }
        .card h3 { font-size: 1.1rem; font-weight: 500; margin-bottom: 8px; color: #fff; }
        .card p  { font-size: .9rem; color: var(--texto-soft); line-height: 1.6; }
 
        /* ── GALERÍA ── */
        .galeria-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
            gap: 16px;
        }
 
        .foto-card {
            background: var(--glass);
            border: 1px solid var(--glass-bord);
            border-radius: var(--radius);
            overflow: hidden;
            transition: transform .3s;
        }
        .foto-card:hover { transform: scale(1.02); }
 
        .foto-card img {
            width: 100%; aspect-ratio: 4/3;
            object-fit: cover; display: block;
        }
 
        .foto-info { padding: 14px; }
        .foto-info h4 { font-size: .95rem; color: #fff; margin-bottom: 4px; }
        .foto-info p  { font-size: .8rem; color: var(--texto-soft); }
 
        .sin-fotos {
            text-align: center;
            color: var(--texto-soft);
            padding: 60px;
            border: 1px dashed var(--glass-bord);
            border-radius: var(--radius);
        }
 
        /* ── FORMULARIO DE CONTACTO ── */
        .contact-wrap {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 50px;
            align-items: start;
        }
 
        @media(max-width:768px) { .contact-wrap { grid-template-columns: 1fr; } }
 
        .contact-info h3 {
            font-family: 'Playfair Display', serif;
            font-size: 1.5rem;
            color: #fff;
            margin-bottom: 16px;
        }
        .contact-info p { color: var(--texto-soft); line-height: 1.7; font-size: .9rem; }
 
        .contact-datos { margin-top: 28px; display: flex; flex-direction: column; gap: 12px; }
        .dato-item {
            display: flex; align-items: center; gap: 12px;
            color: var(--texto-soft); font-size: .88rem;
        }
        .dato-icon { font-size: 1.2rem; }
 
        .form-glass {
            background: var(--glass);
            border: 1px solid var(--glass-bord);
            border-radius: var(--radius);
            padding: 32px;
        }
 
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; font-size: .8rem; color: var(--texto-soft); margin-bottom: 6px; font-weight: 500; }
 
        .form-glass input,
        .form-glass textarea,
        .form-glass select {
            width: 100%;
            background: rgba(255,255,255,0.05);
            border: 1px solid rgba(0,212,255,0.15);
            border-radius: 8px;
            padding: 11px 14px;
            color: var(--texto);
            font-family: 'DM Sans', sans-serif;
            font-size: .9rem;
            transition: border-color .2s;
            outline: none;
        }
        .form-glass input:focus,
        .form-glass textarea:focus {
            border-color: var(--cyan);
        }
        .form-glass textarea { resize: vertical; min-height: 110px; }
 
        .btn-submit {
            width: 100%;
            background: var(--cyan);
            color: var(--azul-deep);
            border: none;
            padding: 13px;
            border-radius: 30px;
            font-weight: 600;
            font-size: .95rem;
            cursor: pointer;
            transition: all .25s;
            font-family: 'DM Sans', sans-serif;
        }
        .btn-submit:hover { background: #fff; transform: translateY(-1px); }
 
        .alert {
            padding: 11px 16px; border-radius: 8px;
            font-size: .88rem; margin-bottom: 16px;
        }
        .alert-ok    { background: rgba(0,255,120,0.12); border: 1px solid rgba(0,255,120,0.3); color: #5fffaa; }
        .alert-error { background: rgba(255,60,60,0.12); border: 1px solid rgba(255,60,60,0.3); color: #ff8080; }
 
        /* ── MODAL LOGIN ── */
        .modal-overlay {
            display: none;
            position: fixed; inset: 0;
            background: rgba(4,25,46,0.85);
            backdrop-filter: blur(8px);
            z-index: 200;
            align-items: center;
            justify-content: center;
        }
        .modal-overlay.open { display: flex; }
 
        .modal-box {
            background: var(--azul-dark);
            border: 1px solid var(--glass-bord);
            border-radius: 18px;
            padding: 40px;
            width: 100%; max-width: 420px;
            position: relative;
        }
 
        .modal-close {
            position: absolute; top: 16px; right: 20px;
            background: none; border: none;
            color: var(--texto-soft); font-size: 1.3rem;
            cursor: pointer;
        }
 
        .tab-btns {
            display: flex; gap: 0; margin-bottom: 28px;
            background: rgba(255,255,255,0.04);
            border-radius: 30px; padding: 4px;
        }
        .tab-btn {
            flex: 1; padding: 8px;
            background: none; border: none;
            color: var(--texto-soft); font-size: .88rem;
            cursor: pointer; border-radius: 26px;
            font-family: 'DM Sans', sans-serif;
            transition: all .2s;
        }
        .tab-btn.active { background: var(--cyan); color: var(--azul-deep); font-weight: 600; }
 
        .tab-panel { display: none; }
        .tab-panel.active { display: block; }
 
        .modal-title {
            font-family: 'Playfair Display', serif;
            font-size: 1.5rem; color: #fff;
            margin-bottom: 6px;
        }
        .modal-sub { color: var(--texto-soft); font-size: .88rem; margin-bottom: 24px; }
 
        /* ── MIS MENSAJES ── */
        .mis-mensajes-list { display: flex; flex-direction: column; gap: 14px; }
 
        .mensaje-item {
            background: var(--glass);
            border: 1px solid var(--glass-bord);
            border-radius: 10px;
            padding: 18px;
        }
        .mensaje-fecha { font-size: .75rem; color: var(--texto-soft); margin-top: 8px; }
 
        /* ── DIVIDER ── */
        .divider {
            height: 1px;
            background: linear-gradient(90deg, transparent, var(--glass-bord), transparent);
            margin: 0 5%;
        }
 
        /* ── FOOTER ── */
        footer {
            background: var(--azul-dark);
            border-top: 1px solid var(--glass-bord);
            text-align: center;
            padding: 32px 5%;
        }
        footer p { color: var(--texto-soft); font-size: .85rem; }
        footer strong { color: var(--cyan); }
    </style>
</head>
<body>
 
<!-- ─── HEADER ─────────────────────────────────────────────────────────────── -->
<header>
    <a href="#inicio" class="logo">💧 Cuidemos el Agua</a>
    <nav>
        <a href="#inicio">Inicio</a>
        <a href="#problema">Problemas</a>
        <a href="#tips">Consejos</a>
        <a href="#galeria">Galería</a>
        <a href="#contacto">Contacto</a>
        <?php if ($logueado): ?>
            <span class="user-tag">👤 <?= htmlspecialchars($_SESSION['nombre']) ?></span>
            <?php if ($es_admin): ?>
                <a href="admin.php" class="btn-login btn-admin">⚙️ Admin</a>
            <?php endif; ?>
            <a href="?logout=1" class="btn-login">Salir</a>
        <?php else: ?>
            <a href="#" class="btn-login" onclick="abrirModal();return false;">Iniciar sesión</a>
        <?php endif; ?>
    </nav>
</header>
 
<!-- ─── HERO ───────────────────────────────────────────────────────────────── -->
<section id="inicio" class="hero">
    <div class="hero-bg"></div>
    <div class="hero-rings">
        <div class="ring"></div>
        <div class="ring"></div>
        <div class="ring"></div>
    </div>
    <div class="hero-content">
        <div class="hero-tag">Vega de San Marcos · Iniciativa Comunitaria</div>
        <h1>El <span>agua</span> es<br>vida.</h1>
        <p>Juntos podemos proteger el recurso más valioso de nuestra comunidad. Aprende, actúa y comparte.</p>
        <div class="hero-btns">
            <a href="#tips" class="btn-primary">Ver consejos</a>
            <a href="#contacto" class="btn-ghost">Contáctanos</a>
        </div>
    </div>
</section>
 
<div class="divider"></div>
 
<!-- ─── PROBLEMAS ──────────────────────────────────────────────────────────── -->
<div id="problema" class="section">
    <div class="section-label">La situación</div>
    <div class="section-title">Problemas del agua en nuestra comunidad</div>
    <div class="cards cards-3">
        <div class="card">
            <div class="card-icon">🚱</div>
            <h3>Escasez</h3>
            <p>El agua potable es un recurso limitado que se agota con el mal uso y el cambio climático.</p>
        </div>
        <div class="card">
            <div class="card-icon">☣️</div>
            <h3>Contaminación</h3>
            <p>Los ríos, pozos y manantiales locales sufren contaminación por residuos y agroquímicos.</p>
        </div>
        <div class="card">
            <div class="card-icon">💸</div>
            <h3>Desperdicio</h3>
            <p>Una familia promedio desperdicia hasta 150 litros al día por malos hábitos y fugas.</p>
        </div>
    </div>
</div>
 
<div class="divider"></div>
 
<!-- ─── CONSEJOS ───────────────────────────────────────────────────────────── -->
<div id="tips" class="section">
    <div class="section-label">Acciones concretas</div>
    <div class="section-title">¿Cómo puedes ayudar?</div>
    <div class="cards cards-3">
        <div class="card">
            <div class="card-icon">🚰</div>
            <h3>Cierra la llave</h3>
            <p>Al lavarte los dientes o enjabonarte cierra el grifo. Ahorras hasta 12 litros por minuto.</p>
        </div>
        <div class="card">
            <div class="card-icon">🔧</div>
            <h3>Repara fugas</h3>
            <p>Un grifo que gotea desperdicia 30 litros al día. Revisa tuberías y llaves regularmente.</p>
        </div>
        <div class="card">
            <div class="card-icon">🪣</div>
            <h3>Usa cubeta</h3>
            <p>Lavar el auto con manguera usa 200 litros; con cubeta, solo 20. Pequeño cambio, gran impacto.</p>
        </div>
        <div class="card">
            <div class="card-icon">🌧️</div>
            <h3>Capta lluvia</h3>
            <p>Recolecta agua de lluvia para regar plantas o limpiar. Es fácil y gratis.</p>
        </div>
        <div class="card">
            <div class="card-icon">🥗</div>
            <h3>Reduce carne</h3>
            <p>Producir 1 kg de carne requiere hasta 15,000 litros de agua. Reducir su consumo ayuda.</p>
        </div>
        <div class="card">
            <div class="card-icon">📢</div>
            <h3>Difunde</h3>
            <p>Comparte esta información en tu familia y comunidad. Cada persona que aprende marca la diferencia.</p>
        </div>
    </div>
</div>
 
<div class="divider"></div>
 
<!-- ─── GALERÍA ────────────────────────────────────────────────────────────── -->
<div id="galeria" class="section">
    <div class="section-label">Nuestra comunidad</div>
    <div class="section-title">Galería fotográfica</div>
 
    <?php if (empty($fotos)): ?>
        <div class="sin-fotos">
            <div style="font-size:3rem;margin-bottom:12px">📷</div>
            <p>Aún no hay fotos publicadas.</p>
            <?php if ($es_admin): ?>
                <p style="margin-top:8px"><a href="admin.php#fotos" style="color:var(--cyan)">Agrega fotos desde el panel admin →</a></p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="galeria-grid">
            <?php foreach ($fotos as $foto): ?>
                <div class="foto-card">
                    <img src="<?= htmlspecialchars($foto['ruta']) ?>"
                         alt="<?= htmlspecialchars($foto['titulo']) ?>"
                         onerror="this.src='https://images.unsplash.com/photo-1502082553048-f009c37129b9?w=400'">
                    <div class="foto-info">
                        <h4><?= htmlspecialchars($foto['titulo']) ?></h4>
                        <?php if ($foto['descripcion']): ?>
                            <p><?= htmlspecialchars($foto['descripcion']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
 
<div class="divider"></div>
 
<!-- ─── CONTACTO ──────────────────────────────────────────────────────────── -->
<div id="contacto" class="section">
    <div class="section-label">Comunícate</div>
    <div class="section-title">Contáctanos</div>
 
    <div class="contact-wrap">
        <!-- Info de contacto -->
        <div class="contact-info">
            <h3>¿Tienes alguna duda, sugerencia o quieres unirte?</h3>
            <p>Escríbenos y nos pondremos en contacto contigo. Tu voz importa para proteger el agua de Vega de San Marcos.</p>
            <div class="contact-datos">
                <div class="dato-item">
                    <span class="dato-icon">📍</span>
                    <span>Vega de San Marcos, México</span>
                </div>
                <div class="dato-item">
                    <span class="dato-icon">📧</span>
                    <span>contacto@cuidemoselagua.gt.tc</span>
                </div>
                <div class="dato-item">
                    <span class="dato-icon">🕐</span>
                    <span>Respondemos en menos de 24 horas</span>
                </div>
            </div>
        </div>
 
        <!-- Formulario -->
        <div class="form-glass">
            <?php if ($msg_contacto === 'success'): ?>
                <div class="alert alert-ok">✅ Mensaje enviado con éxito. Te contactaremos pronto.</div>
            <?php elseif ($msg_contacto === 'error'): ?>
                <div class="alert alert-error">❌ Error al enviar. Intenta de nuevo.</div>
            <?php elseif ($msg_contacto === 'campos'): ?>
                <div class="alert alert-error">⚠️ Por favor completa todos los campos.</div>
            <?php endif; ?>
 
            <form method="POST" action="#contacto">
                <input type="hidden" name="accion" value="contacto">
                <div class="form-group">
                    <label>Tu nombre</label>
                    <input type="text" name="nombre" placeholder="Nombre completo" required
                           value="<?= $logueado ? htmlspecialchars($_SESSION['nombre']) : '' ?>">
                </div>
                <div class="form-group">
                    <label>Correo electrónico</label>
                    <input type="email" name="correo" placeholder="correo@ejemplo.com" required>
                </div>
                <div class="form-group">
                    <label>Mensaje</label>
                    <textarea name="mensaje" placeholder="Escribe tu mensaje aquí..." required></textarea>
                </div>
                <button type="submit" class="btn-submit">Enviar mensaje →</button>
            </form>
        </div>
    </div>
</div>
 
<!-- ─── MIS MENSAJES (usuario logueado) ───────────────────────────────────── -->
<?php if ($logueado && !$es_admin && !empty($mis_mensajes)): ?>
<div class="divider"></div>
<div class="section">
    <div class="section-label">Tu historial</div>
    <div class="section-title">Mis mensajes enviados</div>
    <div class="mis-mensajes-list">
        <?php foreach ($mis_mensajes as $m): ?>
            <div class="mensaje-item">
                <p><?= htmlspecialchars($m['mensaje']) ?></p>
                <div class="mensaje-fecha">📅 <?= date('d/m/Y H:i', strtotime($m['creado_en'])) ?>
                    <?= $m['leido'] ? ' · <span style="color:var(--cyan)">✓ Leído</span>' : '' ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
 
<!-- ─── FOOTER ─────────────────────────────────────────────────────────────── -->
<footer>
    <p>© 2026 <strong>Cuidemos el Agua</strong> · Vega de San Marcos · Todos los derechos reservados</p>
</footer>
 
<!-- ─── MODAL LOGIN / REGISTRO ────────────────────────────────────────────── -->
<div class="modal-overlay" id="modalLogin">
    <div class="modal-box">
        <button class="modal-close" onclick="cerrarModal()">✕</button>
 
        <div class="tab-btns">
            <button class="tab-btn active" onclick="cambiarTab('login',this)">Iniciar sesión</button>
            <button class="tab-btn"        onclick="cambiarTab('registro',this)">Registrarse</button>
        </div>
 
        <!-- Login -->
        <div class="tab-panel active" id="tab-login">
            <div class="modal-title">Bienvenido</div>
            <div class="modal-sub">Accede a tu cuenta para ver tus mensajes</div>
            <?php if ($msg_login): ?>
                <div class="alert alert-error"><?= htmlspecialchars($msg_login) ?></div>
            <?php endif; ?>
            <form method="POST" action="#contacto">
                <input type="hidden" name="accion" value="login">
                <div class="form-group">
                    <label>Correo</label>
                    <input type="email" name="correo_login" placeholder="correo@ejemplo.com" required>
                </div>
                <div class="form-group">
                    <label>Contraseña</label>
                    <input type="password" name="password_login" placeholder="••••••••" required>
                </div>
                <button type="submit" class="btn-submit">Entrar →</button>
            </form>
        </div>
 
        <!-- Registro -->
        <div class="tab-panel" id="tab-registro">
            <div class="modal-title">Crear cuenta</div>
            <div class="modal-sub">Regístrate para seguir tu participación</div>
            <form method="POST" action="#contacto">
                <input type="hidden" name="accion" value="registro">
                <div class="form-group">
                    <label>Nombre</label>
                    <input type="text" name="reg_nombre" placeholder="Tu nombre" required>
                </div>
                <div class="form-group">
                    <label>Correo</label>
                    <input type="email" name="reg_correo" placeholder="correo@ejemplo.com" required>
                </div>
                <div class="form-group">
                    <label>Contraseña</label>
                    <input type="password" name="reg_password" placeholder="Mínimo 6 caracteres" required minlength="6">
                </div>
                <button type="submit" class="btn-submit">Registrarme →</button>
            </form>
        </div>
    </div>
</div>
 
<script>
function abrirModal() {
    document.getElementById('modalLogin').classList.add('open');
}
function cerrarModal() {
    document.getElementById('modalLogin').classList.remove('open');
}
function cambiarTab(tab, btn) {
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
    btn.classList.add('active');
    document.getElementById('tab-' + tab).classList.add('active');
}
// Abrir modal si hay error de login
<?php if ($msg_login): ?>
document.addEventListener('DOMContentLoaded', abrirModal);
<?php endif; ?>
// Cerrar al click fuera
document.getElementById('modalLogin').addEventListener('click', function(e) {
    if (e.target === this) cerrarModal();
});
</script>
</body>
</html>