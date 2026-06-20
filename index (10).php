<?php
session_start();

$DB_HOST = 'sql311.infinityfree.com';
$DB_USER = 'if0_42002628';
$DB_PASS = '2Vz6C9M3t3';
$DB_NAME = 'if0_42002628_cuidemoselagua';

function getDB($h,$u,$p,$n){$c=new mysqli($h,$u,$p,$n);if($c->connect_error)return null;$c->set_charset("utf8mb4");return $c;}
$conn = getDB($DB_HOST,$DB_USER,$DB_PASS,$DB_NAME);

$msg_contacto=''; $msg_login=''; $msg_foto='';
$logueado = isset($_SESSION['uid']);
$es_admin  = $logueado && $_SESSION['rol']==='admin';

if($_SERVER['REQUEST_METHOD']==='POST'){
  $accion = $_POST['accion']??'';

  if($accion==='login'){
    $c=trim($_POST['correo_login']??''); $p=$_POST['password_login']??'';
    if($conn&&$c&&$p){
      $st=$conn->prepare("SELECT id,nombre,password,rol FROM usuarios WHERE correo=? LIMIT 1");
      $st->bind_param("s",$c);$st->execute();$r=$st->get_result()->fetch_assoc();$st->close();
      if($r&&password_verify($p,$r['password'])){
        $_SESSION['uid']=$r['id'];$_SESSION['nombre']=$r['nombre'];$_SESSION['rol']=$r['rol'];
        header("Location:".($r['rol']==='admin'?"admin.php":"index.php#inicio"));exit;
      }else{$msg_login='Correo o contraseña incorrectos.';}
    }else{$msg_login='Completa todos los campos.';}
  }

  if($accion==='registro'){
    $nom=trim($_POST['reg_nombre']??'');$co=trim($_POST['reg_correo']??'');$pw=$_POST['reg_password']??'';
    if($conn&&$nom&&$co&&$pw){
      $h=password_hash($pw,PASSWORD_DEFAULT);
      $st=$conn->prepare("INSERT INTO usuarios (nombre,correo,password,rol) VALUES(?,?,?,'usuario')");
      $st->bind_param("sss",$nom,$co,$h);
      if($st->execute()){$_SESSION['uid']=$conn->insert_id;$_SESSION['nombre']=$nom;$_SESSION['rol']='usuario';header("Location:index.php#inicio");exit;}
      else{$msg_login='El correo ya está registrado.';}
      $st->close();
    }else{$msg_login='Completa todos los campos.';}
  }

  if($accion==='contacto'){
    $n=trim($_POST['nombre']??'');$c=trim($_POST['correo']??'');$m=trim($_POST['mensaje']??'');
    if($conn&&$n&&$c&&$m){
      $st=$conn->prepare("INSERT INTO mensajes (nombre,correo,mensaje) VALUES(?,?,?)");
      $st->bind_param("sss",$n,$c,$m);
      $msg_contacto=$st->execute()?'success':'error';$st->close();
    }else{$msg_contacto='campos';}
  }

  if($accion==='proponer_foto'){
    if(!$logueado){
      $msg_foto='error_auth';
    }else{
      $t=trim($_POST['foto_titulo']??'');$d=trim($_POST['foto_descripcion']??'');

      if(!isset($_FILES['foto_archivo']) || $_FILES['foto_archivo']['error'] !== UPLOAD_ERR_OK){
        $msg_foto='campos';
      }else{
        $archivo = $_FILES['foto_archivo'];
        $tipos_validos = ['image/jpeg','image/png','image/gif','image/webp'];
        $tamano_max = 4 * 1024 * 1024; // 4MB

        if(!in_array($archivo['type'], $tipos_validos)){
          $msg_foto = 'tipo_invalido';
        }elseif($archivo['size'] > $tamano_max){
          $msg_foto = 'muy_grande';
        }elseif(!$t){
          $msg_foto = 'campos';
        }else{
          $datos_imagen = file_get_contents($archivo['tmp_name']);
          $base64 = 'data:'.$archivo['type'].';base64,'.base64_encode($datos_imagen);

          $st=$conn->prepare("INSERT INTO fotos (titulo,descripcion,ruta,activa,estado,usuario_id,propuesto_por) VALUES(?,?,?,0,'pendiente',?,?)");
          $uid=(int)$_SESSION['uid'];$nom=$_SESSION['nombre'];
          $st->bind_param("sssis",$t,$d,$base64,$uid,$nom);
          $msg_foto=$st->execute()?'success':'error_db';
          $st->close();
        }
      }
    }
  }
  if($accion==='olvide_pass'){
    $correo_rec = trim($_POST['correo_recuperar']??'');
    if($conn && $correo_rec){
      $st=$conn->prepare("SELECT id, nombre FROM usuarios WHERE correo=? LIMIT 1");
      $st->bind_param("s",$correo_rec);$st->execute();
      $u=$st->get_result()->fetch_assoc();$st->close();
      if($u){
        $codigo = strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        $expira = date('Y-m-d H:i:s', strtotime('+1 hour'));
        $st=$conn->prepare("UPDATE usuarios SET reset_codigo=?, reset_expira=? WHERE id=?");
        $st->bind_param("ssi",$codigo,$expira,$u['id']);
        $st->execute();$st->close();
        $msg_login = 'codigo_generado';
      }else{
        $msg_login = 'No encontramos una cuenta con ese correo.';
      }
    }
  }

  if($accion==='reset_con_codigo'){
    $correo_rec = trim($_POST['correo_reset']??'');
    $codigo_rec = trim($_POST['codigo_reset']??'');
    $pass_nueva = $_POST['nueva_password']??'';
    if($conn && $correo_rec && $codigo_rec && $pass_nueva){
      $st=$conn->prepare("SELECT id, reset_codigo, reset_expira FROM usuarios WHERE correo=? LIMIT 1");
      $st->bind_param("s",$correo_rec);$st->execute();
      $u=$st->get_result()->fetch_assoc();$st->close();
      if($u && $u['reset_codigo'] === strtoupper($codigo_rec) && strtotime($u['reset_expira']) > time()){
        $hash_nuevo = password_hash($pass_nueva, PASSWORD_DEFAULT);
        $st=$conn->prepare("UPDATE usuarios SET password=?, reset_codigo=NULL, reset_expira=NULL WHERE id=?");
        $st->bind_param("si",$hash_nuevo,$u['id']);
        $st->execute();$st->close();
        $msg_login = 'pass_actualizada';
      }else{
        $msg_login = 'Código incorrecto o vencido.';
      }
    }
  }
}

if(isset($_GET['logout'])){session_destroy();header("Location:index.php");exit;}

$fotos_bd=[];
if($conn){$r=$conn->query("SELECT * FROM fotos WHERE activa=1 AND estado='aprobada' ORDER BY creado_en DESC");if($r)$fotos_bd=$r->fetch_all(MYSQLI_ASSOC);}

// Fotos de respaldo: solo agua y naturaleza, nada de fauna ajena al tema
$fotos_placeholder=[
  ['ruta'=>'https://images.unsplash.com/photo-1506905925346-21bda4d32df4?w=900','titulo'=>'Manantial en la sierra','descripcion'=>'Agua cristalina de las montañas de San Marcos'],
  ['ruta'=>'https://images.unsplash.com/photo-1470770841072-f978cf4d019e?w=900','titulo'=>'Lago al amanecer','descripcion'=>'La tranquilidad del agua en las primeras horas del día'],
  ['ruta'=>'https://images.unsplash.com/photo-1441974231531-c6227db76b6e?w=900','titulo'=>'Bosque y arroyo','descripcion'=>'El agua nutre cada árbol de nuestro entorno'],
  ['ruta'=>'https://images.unsplash.com/photo-1500534314209-a25ddb2bd429?w=900','titulo'=>'Cascada natural','descripcion'=>'Riqueza hídrica de nuestra región'],
  ['ruta'=>'https://images.unsplash.com/photo-1559827260-dc66d52bef19?w=900','titulo'=>'Cuenca hidrológica','descripcion'=>'Proteger las cuencas es proteger la vida'],
  ['ruta'=>'https://images.unsplash.com/photo-1518020382113-a7e8fc38eac9?w=900','titulo'=>'Río comunitario','descripcion'=>'El río que une a nuestra comunidad'],
];
$fotos=!empty($fotos_bd)?$fotos_bd:$fotos_placeholder;

$mis_fotos=[];
if($conn&&$logueado&&!$es_admin){
  $st=$conn->prepare("SELECT * FROM fotos WHERE usuario_id=? ORDER BY creado_en DESC");
  $st->bind_param("i",$_SESSION['uid']);$st->execute();
  $mis_fotos=$st->get_result()->fetch_all(MYSQLI_ASSOC);$st->close();
}
function e($s){return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Cuidemos el Agua — Vega de San Marcos</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;0,700;1,400&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
*{margin:0;padding:0;box-sizing:border-box}
html{scroll-behavior:smooth;font-size:16px}
body{font-family:'Inter',sans-serif;background:#fff;color:#0f1c2e;overflow-x:hidden;-webkit-font-smoothing:antialiased}

:root{
  --azul:      #0a5fc4;
  --azul-vivo: #0d72e8;
  --azul-pro:  #062a52;
  --azul-claro:#eef5fd;
  --azul-borde:#cfe2f8;
  --turquesa:  #00c2b8;
  --turquesa-claro: #e0fbf9;
  --coral:     #ff7a59;
  --ambar:     #ffb84d;
  --txt:       #0f1c2e;
  --txt-soft:  #5b6b80;
  --txt-tenue: #8896a8;
  --linea:     #e8edf3;
  --crema:     #fafbfc;
  --r:         10px;
}

/* ═══ NAV ═══ */
header{
  position:sticky;top:0;z-index:300;
  background:rgba(255,255,255,.97);
  backdrop-filter:blur(14px);
  border-bottom:1px solid var(--linea);
  height:76px;padding:0 6%;
  display:flex;align-items:center;justify-content:space-between;
}
.logo{
  font-family:'Cormorant Garamond',serif;
  font-size:1.5rem;font-weight:600;
  color:var(--azul-pro);text-decoration:none;
  display:flex;align-items:center;gap:11px;letter-spacing:-.01em;
}
.logo-gota{
  width:34px;height:34px;border-radius:50%;
  background:var(--azul);display:flex;align-items:center;justify-content:center;
  font-size:1.05rem;color:#fff;flex-shrink:0;
}
nav{display:flex;align-items:center;gap:4px}
nav a{
  color:var(--txt-soft);text-decoration:none;
  font-size:.85rem;font-weight:500;
  padding:9px 16px;border-radius:30px;transition:.2s;
}
nav a:hover{color:var(--azul-pro);background:var(--azul-claro)}
.nav-cta{
  background:var(--azul-pro)!important;color:#fff!important;
  padding:10px 24px!important;font-weight:600!important;
  margin-left:8px;
}
.nav-cta:hover{background:var(--azul-vivo)!important;color:#fff!important}
.nav-user{
  display:flex;align-items:center;gap:8px;
  background:var(--azul-claro);
  padding:7px 16px;border-radius:30px;font-size:.83rem;color:var(--azul-pro);font-weight:600;
  margin-left:4px;
}
.nav-admin-btn{margin-left:6px}

/* ═══ HERO ═══ */
.hero{position:relative;min-height:88vh;display:flex;align-items:center;overflow:hidden}
.hero-bg{position:absolute;inset:0;z-index:0}
.hero-bg img{width:100%;height:100%;object-fit:cover}
.hero-bg::after{
  content:'';position:absolute;inset:0;
  background:linear-gradient(100deg,rgba(6,42,82,.94) 0%,rgba(6,42,82,.78) 38%,rgba(6,42,82,.35) 65%,rgba(6,42,82,.08) 100%);
}
.hero-content{position:relative;z-index:1;padding:0 6%;max-width:680px}
.hero-kicker{
  display:inline-flex;align-items:center;gap:10px;
  font-size:.72rem;font-weight:700;letter-spacing:.16em;text-transform:uppercase;
  color:var(--turquesa);margin-bottom:28px;
  background:rgba(0,194,184,.15);border:1px solid rgba(0,194,184,.4);
  padding:8px 18px;border-radius:30px;width:fit-content;
}
.hero-kicker::before{content:'💧';width:auto;height:auto;background:none;font-size:.9rem}
.hero h1{
  font-family:'Cormorant Garamond',serif;
  font-size:clamp(2.8rem,5.2vw,4.6rem);
  font-weight:600;line-height:1.05;
  color:#fff;margin-bottom:26px;letter-spacing:-.01em;
}
.hero h1 em{font-style:italic;color:#7ec1ff}
.hero-sub{
  font-size:1.05rem;color:rgba(255,255,255,.82);line-height:1.75;
  max-width:480px;margin-bottom:40px;font-weight:300;
}
.hero-acciones{display:flex;gap:16px;flex-wrap:wrap;align-items:center}
.btn-blanco{
  background:#fff;color:var(--azul-pro);
  padding:15px 34px;border-radius:6px;
  text-decoration:none;font-size:.88rem;font-weight:600;
  letter-spacing:.02em;transition:.2s;
}
.btn-blanco:hover{background:#eef5fd;transform:translateY(-1px)}
.btn-fantasma{
  color:#fff;border:1px solid rgba(255,255,255,.45);
  padding:14px 30px;border-radius:6px;
  text-decoration:none;font-size:.88rem;font-weight:500;
  transition:.2s;
}
.btn-fantasma:hover{background:rgba(255,255,255,.1);border-color:#fff}

/* ═══ CINTA STATS ═══ */
.cinta{background:linear-gradient(120deg,var(--azul-pro) 0%,#0a3d6e 60%,#0d4a7a 100%);display:grid;grid-template-columns:repeat(4,1fr)}
.cinta-item{padding:36px 28px;border-right:1px solid rgba(255,255,255,.1);text-align:center}
.cinta-item:last-child{border-right:none}
.cinta-num{font-family:'Cormorant Garamond',serif;font-size:2.5rem;font-weight:600;color:#fff;line-height:1}
.cinta-item:nth-child(2) .cinta-num,.cinta-item:nth-child(4) .cinta-num{color:var(--turquesa)}
.cinta-label{font-size:.72rem;color:rgba(255,255,255,.6);margin-top:8px;text-transform:uppercase;letter-spacing:.1em}

/* ═══ SECCIONES ═══ */
.sec{padding:100px 6%;max-width:1280px;margin:0 auto}
.sec-eyebrow{
  font-size:.7rem;font-weight:700;letter-spacing:.2em;text-transform:uppercase;
  color:var(--azul);margin-bottom:14px;display:flex;align-items:center;gap:10px;
}
.sec-eyebrow::after{content:'';flex:0 0 30px;height:1px;background:var(--azul)}
.sec-titulo{
  font-family:'Cormorant Garamond',serif;
  font-size:clamp(2rem,3.3vw,2.9rem);font-weight:600;
  color:var(--txt);margin-bottom:16px;line-height:1.12;letter-spacing:-.01em;
}
.sec-sub{font-size:.97rem;color:var(--txt-soft);line-height:1.8;max-width:480px;margin-bottom:60px;font-weight:300}

.full-line{border:none;border-top:1px solid var(--linea);margin:0 6%}

/* ═══ PROBLEMA ═══ */
.prob-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:20px}
.prob-card{
  position:relative;border-radius:16px;overflow:hidden;
  min-height:340px;display:flex;flex-direction:column;justify-content:flex-end;
  padding:32px 30px;transition:.35s cubic-bezier(.16,1,.3,1);
}
.prob-card-bg{position:absolute;inset:0;z-index:0}
.prob-card-bg img{width:100%;height:100%;object-fit:cover;transition:transform .5s ease}
.prob-card-bg::after{
  content:'';position:absolute;inset:0;
  background:linear-gradient(180deg,rgba(6,42,82,.15) 0%,rgba(6,42,82,.55) 55%,rgba(6,42,82,.92) 100%);
}
.prob-card:hover .prob-card-bg img{transform:scale(1.08)}
.prob-ico{
  width:52px;height:52px;border-radius:50%;
  display:flex;align-items:center;justify-content:center;
  font-size:1.5rem;margin-bottom:18px;position:relative;z-index:1;
  backdrop-filter:blur(6px);border:1.5px solid rgba(255,255,255,.4);
}
.prob-card:nth-child(1) .prob-ico{background:rgba(255,122,89,.25)}
.prob-card:nth-child(2) .prob-ico{background:rgba(0,194,184,.25)}
.prob-card:nth-child(3) .prob-ico{background:rgba(255,184,77,.25)}
.prob-n{
  position:absolute;top:24px;right:26px;z-index:1;
  font-family:'Cormorant Garamond',serif;font-size:3.6rem;font-weight:600;
  color:rgba(255,255,255,.35);line-height:1;
}
.prob-card h3{font-size:1.2rem;font-weight:700;color:#fff;margin-bottom:10px;position:relative;z-index:1}
.prob-card p{font-size:.87rem;color:rgba(255,255,255,.85);line-height:1.7;position:relative;z-index:1}

/* ═══ GALERÍA ═══ */
.galeria-bg{background:var(--crema);border-top:1px solid var(--linea);border-bottom:1px solid var(--linea)}
.galeria-inner{padding:100px 6%;max-width:1280px;margin:0 auto}
.galeria-head{display:flex;align-items:flex-end;justify-content:space-between;margin-bottom:44px;gap:24px;flex-wrap:wrap}

.btn-proponer{
  display:inline-flex;align-items:center;gap:10px;
  background:linear-gradient(135deg,var(--azul-pro),var(--turquesa));
  color:#fff;
  padding:14px 28px;border-radius:6px;
  font-size:.88rem;font-weight:600;letter-spacing:.02em;
  border:none;cursor:pointer;font-family:'Inter',sans-serif;
  transition:.2s;box-shadow:0 6px 20px rgba(0,194,184,.25);
}
.btn-proponer:hover{transform:translateY(-2px);box-shadow:0 10px 28px rgba(0,194,184,.4)}
.btn-proponer svg{width:17px;height:17px}
.btn-proponer-bloqueo{
  display:inline-flex;align-items:center;gap:9px;
  border:1.5px dashed var(--azul-borde);
  color:var(--azul);background:transparent;
  padding:13px 26px;border-radius:6px;
  font-size:.86rem;font-weight:500;cursor:pointer;
  font-family:'Inter',sans-serif;transition:.2s;
}
.btn-proponer-bloqueo:hover{background:var(--azul-claro);border-color:var(--azul)}

.galeria-grid{columns:3 270px;gap:20px}
.foto-card{
  break-inside:avoid;margin-bottom:20px;
  border:1px solid var(--linea);border-radius:10px;
  overflow:hidden;background:#fff;
  position:relative;transition:.3s;
}
.foto-card:hover{border-color:var(--azul-borde);box-shadow:0 14px 36px rgba(10,42,82,.1);transform:translateY(-3px)}
.foto-card img{width:100%;display:block;transition:.4s}
.foto-card:hover img{transform:scale(1.03)}
.foto-meta{padding:18px 20px}
.foto-meta h4{font-family:'Cormorant Garamond',serif;font-size:1.12rem;font-weight:600;color:var(--txt);margin-bottom:5px}
.foto-meta p{font-size:.8rem;color:var(--txt-soft);line-height:1.55}
.foto-autor{
  position:absolute;top:12px;left:12px;
  background:rgba(255,255,255,.95);
  font-size:.66rem;font-weight:700;color:var(--azul-pro);
  padding:5px 11px;border-radius:20px;letter-spacing:.02em;
}

/* ═══ MODALES ═══ */
.modal-bg{
  display:none;position:fixed;inset:0;
  background:rgba(6,28,52,.6);
  backdrop-filter:blur(8px);z-index:600;
  align-items:center;justify-content:center;padding:20px;overflow-y:auto;
}
.modal-bg.abierto{display:flex}
.modal-caja{
  background:#fff;border-radius:16px;
  width:100%;max-width:480px;padding:42px;
  position:relative;animation:subirModal .28s ease;
  margin:auto;
}
@keyframes subirModal{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}
.modal-cerrar{
  position:absolute;top:18px;right:20px;
  background:var(--crema);border:none;font-size:1.1rem;
  color:var(--txt-soft);cursor:pointer;transition:.15s;
  width:34px;height:34px;display:flex;align-items:center;justify-content:center;
  border-radius:50%;
}
.modal-cerrar:hover{background:var(--linea);color:var(--txt)}
.modal-ico{
  width:52px;height:52px;border-radius:50%;
  background:var(--azul-claro);display:flex;align-items:center;justify-content:center;
  font-size:1.5rem;margin-bottom:18px;
}
.modal-titulo{font-family:'Cormorant Garamond',serif;font-size:1.75rem;font-weight:600;color:var(--txt);margin-bottom:8px}
.modal-sub{font-size:.86rem;color:var(--txt-soft);line-height:1.7;margin-bottom:30px}

.tabs{display:flex;border-bottom:1px solid var(--linea);margin-bottom:30px}
.tab-btn{
  flex:1;padding:11px;background:none;border:none;
  font-size:.86rem;font-weight:500;color:var(--txt-soft);
  cursor:pointer;font-family:'Inter',sans-serif;
  border-bottom:2px solid transparent;margin-bottom:-1px;transition:.15s;
}
.tab-btn.activo{color:var(--azul-pro);border-bottom-color:var(--azul-pro);font-weight:600}
.tab-panel{display:none}.tab-panel.activo{display:block}

.fg{margin-bottom:18px}
.fg label{display:block;font-size:.73rem;font-weight:600;letter-spacing:.05em;color:var(--txt-soft);margin-bottom:6px;text-transform:uppercase}
.fg input[type=text],.fg input[type=email],.fg input[type=password],.fg textarea{
  width:100%;background:#fff;
  border:1px solid var(--linea);border-radius:7px;
  padding:11px 14px;color:var(--txt);
  font-family:'Inter',sans-serif;font-size:.9rem;outline:none;transition:.2s;
}
.fg input:focus,.fg textarea:focus{border-color:var(--azul);box-shadow:0 0 0 3px rgba(10,95,196,.1)}
.fg textarea{resize:vertical;min-height:90px}
.btn-enviar{
  width:100%;background:var(--azul-pro);color:#fff;
  border:none;padding:14px;border-radius:7px;
  font-weight:600;font-size:.9rem;cursor:pointer;
  font-family:'Inter',sans-serif;transition:.2s;letter-spacing:.02em;
}
.btn-enviar:hover{background:var(--azul-vivo)}
.btn-enviar:disabled{background:var(--txt-tenue);cursor:not-allowed}

/* Selector de archivo bonito */
.dropzone{
  border:1.5px dashed var(--azul-borde);
  border-radius:10px;padding:28px 20px;
  text-align:center;cursor:pointer;transition:.2s;
  background:var(--azul-claro);position:relative;overflow:hidden;
}
.dropzone:hover{border-color:var(--azul);background:#e4f0fc}
.dropzone input[type=file]{
  position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%;
}
.dropzone-ico{font-size:1.8rem;margin-bottom:8px}
.dropzone-txt{font-size:.86rem;color:var(--azul-pro);font-weight:600;margin-bottom:3px}
.dropzone-sub{font-size:.74rem;color:var(--txt-soft)}
.preview-archivo{margin-top:12px;border-radius:8px;overflow:hidden;border:1px solid var(--linea);display:none;position:relative}
.preview-archivo img{width:100%;max-height:220px;object-fit:cover;display:block}
.preview-quitar{
  position:absolute;top:8px;right:8px;
  background:rgba(15,28,46,.7);color:#fff;border:none;
  width:28px;height:28px;border-radius:50%;cursor:pointer;
  font-size:.9rem;display:flex;align-items:center;justify-content:center;
}

.alerta{padding:13px 16px;border-radius:7px;font-size:.85rem;margin-bottom:18px;line-height:1.55}
.alerta-ok {background:#e9f7ef;border:1px solid #a3ddbb;color:#1a6b3d}
.alerta-err{background:#fdedec;border:1px solid #f3b9b6;color:#9c2c25}

/* ═══ MIS FOTOS ═══ */
.mis-fotos-wrap{margin-top:64px;padding-top:56px;border-top:1px solid var(--linea)}
.mis-fotos-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(155px,1fr));gap:14px;margin-top:24px}
.mi-foto{border:1px solid var(--linea);border-radius:9px;overflow:hidden;background:#fff;transition:.2s}
.mi-foto:hover{border-color:var(--azul-borde);box-shadow:0 6px 20px rgba(10,42,82,.08)}
.mi-foto img{width:100%;aspect-ratio:4/3;object-fit:cover;display:block}
.mi-foto-info{padding:11px}
.mi-foto-info p{font-size:.79rem;font-weight:600;color:var(--txt);margin-bottom:7px;overflow:hidden;white-space:nowrap;text-overflow:ellipsis}
.chip{display:inline-block;padding:4px 10px;border-radius:12px;font-size:.66rem;font-weight:700;letter-spacing:.02em}
.chip-pend{background:#fef6e0;color:#8a6500}
.chip-ok  {background:#e9f7ef;color:#1a6b3d}
.chip-rej {background:#fdedec;color:#9c2c25}

/* ═══ TIPS ═══ */
.tips-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:18px}
.tip{padding:36px 32px;background:#fff;border:1px solid var(--linea);border-radius:14px;transition:.2s;border-top:3px solid transparent}
.tip:hover{background:var(--crema)}
.tip-ico{
  width:48px;height:48px;border-radius:50%;
  display:flex;align-items:center;justify-content:center;font-size:1.35rem;margin-bottom:18px;
}
.tip:nth-child(1){border-top-color:var(--azul)}
.tip:nth-child(2){border-top-color:var(--turquesa)}
.tip:nth-child(3){border-top-color:var(--coral)}
.tip:nth-child(4){border-top-color:var(--ambar)}
.tip:nth-child(5){border-top-color:var(--azul)}
.tip:nth-child(6){border-top-color:var(--turquesa)}
.tip:nth-child(1) .tip-ico{background:var(--azul-claro)}
.tip:nth-child(2) .tip-ico{background:var(--turquesa-claro)}
.tip:nth-child(3) .tip-ico{background:#ffeee7}
.tip:nth-child(4) .tip-ico{background:#fff6e6}
.tip:nth-child(5) .tip-ico{background:var(--azul-claro)}
.tip:nth-child(6) .tip-ico{background:var(--turquesa-claro)}
.tip h3{font-size:1rem;font-weight:600;color:var(--txt);margin-bottom:9px}
.tip p{font-size:.86rem;color:var(--txt-soft);line-height:1.72}

/* ═══ IMPACTO VISUAL ═══ */
.impacto-bg{background:var(--azul-pro);position:relative;overflow:hidden}
.impacto-bg::before{
  content:'';position:absolute;top:-50%;right:-10%;width:600px;height:600px;
  background:radial-gradient(circle,rgba(0,194,184,.25),transparent 70%);
}
.impacto-inner{position:relative;z-index:1;padding:100px 6%;max-width:1280px;margin:0 auto}
.impacto-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:24px;margin-top:48px}
.impacto-card{
  border-radius:16px;overflow:hidden;position:relative;
  aspect-ratio:4/5;transition:.4s cubic-bezier(.16,1,.3,1);
}
.impacto-card img{width:100%;height:100%;object-fit:cover;transition:transform .5s ease}
.impacto-card:hover{transform:translateY(-6px)}
.impacto-card:hover img{transform:scale(1.08)}
.impacto-card::after{
  content:'';position:absolute;inset:0;
  background:linear-gradient(180deg,transparent 40%,rgba(6,42,82,.9) 100%);
}
.impacto-card-txt{
  position:absolute;bottom:0;left:0;right:0;padding:24px;z-index:1;
}
.impacto-card-txt .num{font-family:'Cormorant Garamond',serif;font-size:2.4rem;font-weight:700;color:var(--turquesa);line-height:1}
.impacto-card-txt p{font-size:.85rem;color:#fff;margin-top:4px;font-weight:500}

/* ═══ CONTACTO ═══ */
.contacto-grid{display:grid;grid-template-columns:5fr 7fr;gap:84px;align-items:start}
.cinfo h3{font-family:'Cormorant Garamond',serif;font-size:1.95rem;font-weight:600;color:var(--txt);margin-bottom:16px;line-height:1.2;letter-spacing:-.01em}
.cinfo p{font-size:.92rem;color:var(--txt-soft);line-height:1.78;margin-bottom:32px}
.dato{display:flex;align-items:center;gap:13px;font-size:.87rem;color:var(--txt-soft);margin-bottom:13px}
.dato-ico{width:34px;height:34px;background:var(--azul-claro);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.95rem;flex-shrink:0}
.form-card{background:#fff;border:1px solid var(--linea);border-radius:var(--r);padding:40px}

@media(max-width:768px){
  .contacto-grid{grid-template-columns:1fr;gap:48px}
  .prob-grid{grid-template-columns:1fr}
  .prob-card{border-right:none;border-bottom:1px solid var(--linea)}
  .cinta{grid-template-columns:1fr 1fr}
  .cinta-item{border-right:none;border-bottom:1px solid rgba(255,255,255,.1)}
  .galeria-grid{columns:1}
  nav a:not(.nav-cta):not(.nav-user):not(.nav-admin-btn){display:none}
}

/* ═══ FOOTER ═══ */
footer{background:var(--azul-pro);padding:52px 6%;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:20px}
.footer-logo{font-family:'Cormorant Garamond',serif;font-size:1.3rem;color:#fff;font-weight:600;display:flex;align-items:center;gap:10px}
footer p{font-size:.8rem;color:rgba(255,255,255,.5)}
.footer-cta{background:#fff;color:var(--azul-pro);padding:10px 22px;border-radius:6px;font-size:.82rem;font-weight:600;text-decoration:none;transition:.15s}
.footer-cta:hover{background:#eef5fd}

/* ═══════════════════════ ANIMACIONES ═══════════════════════ */

/* Hero: aparición suave + flotación de la imagen */
@keyframes heroFadeUp{
  from{opacity:0;transform:translateY(28px)}
  to{opacity:1;transform:translateY(0)}
}
.hero-kicker,.hero h1,.hero-sub,.hero-acciones{
  opacity:0;animation:heroFadeUp .8s cubic-bezier(.16,1,.3,1) forwards;
}
.hero-kicker{animation-delay:.05s}
.hero h1{animation-delay:.15s}
.hero-sub{animation-delay:.3s}
.hero-acciones{animation-delay:.45s}

@keyframes flotar{
  0%,100%{transform:translateY(0)}
  50%{transform:translateY(-10px)}
}
.hero-bg img{animation:zoomLento 18s ease-in-out infinite alternate}
@keyframes zoomLento{from{transform:scale(1)}to{transform:scale(1.08)}}

/* Cinta de stats: contador entra con rebote leve */
.cinta-item{
  opacity:0;transform:translateY(16px);
  animation:statPop .6s cubic-bezier(.34,1.56,.64,1) forwards;
}
.cinta-item:nth-child(1){animation-delay:.1s}
.cinta-item:nth-child(2){animation-delay:.22s}
.cinta-item:nth-child(3){animation-delay:.34s}
.cinta-item:nth-child(4){animation-delay:.46s}
@keyframes statPop{to{opacity:1;transform:translateY(0)}}

/* Reveal genérico al hacer scroll */
.reveal{opacity:0;transform:translateY(32px);transition:opacity .7s cubic-bezier(.16,1,.3,1),transform .7s cubic-bezier(.16,1,.3,1)}
.reveal.visible{opacity:1;transform:translateY(0)}
.reveal-stagger > *{opacity:0;transform:translateY(24px);transition:opacity .6s cubic-bezier(.16,1,.3,1),transform .6s cubic-bezier(.16,1,.3,1)}
.reveal-stagger.visible > *{opacity:1;transform:translateY(0)}
.reveal-stagger.visible > *:nth-child(1){transition-delay:0s}
.reveal-stagger.visible > *:nth-child(2){transition-delay:.08s}
.reveal-stagger.visible > *:nth-child(3){transition-delay:.16s}
.reveal-stagger.visible > *:nth-child(4){transition-delay:.24s}
.reveal-stagger.visible > *:nth-child(5){transition-delay:.32s}
.reveal-stagger.visible > *:nth-child(6){transition-delay:.4s}

/* Hovers más vivos */
.prob-card{transition:.35s cubic-bezier(.16,1,.3,1)}
.prob-card:hover{transform:translateY(-8px);box-shadow:0 24px 48px rgba(6,42,82,.28);z-index:2}
.prob-card:hover .prob-ico{transform:scale(1.15) rotate(-6deg)}
.prob-ico{transition:transform .35s cubic-bezier(.34,1.56,.64,1)}

.tip{transition:.3s cubic-bezier(.16,1,.3,1)}
.tip:hover{transform:translateY(-6px) scale(1.015);box-shadow:0 16px 32px rgba(10,42,82,.1);z-index:2}
.tip:hover .tip-ico{transform:scale(1.2) rotate(8deg);background:var(--azul);color:#fff}
.tip-ico{transition:.35s cubic-bezier(.34,1.56,.64,1)}

.foto-card{transition:.4s cubic-bezier(.16,1,.3,1)}
.foto-card:hover{transform:translateY(-8px) scale(1.015)}

.btn-blanco,.btn-fantasma,.btn-azul,.btn-proponer,.footer-cta{
  position:relative;overflow:hidden;
}
.btn-blanco::after,.btn-azul::after,.btn-proponer::after{
  content:'';position:absolute;top:50%;left:50%;width:0;height:0;
  background:rgba(255,255,255,.35);border-radius:50%;
  transform:translate(-50%,-50%);transition:width .5s,height .5s;
}
.btn-blanco:active::after,.btn-azul:active::after,.btn-proponer:active::after{width:300px;height:300px}

/* Logo: pulso sutil en la gota */
.logo-gota{transition:transform .3s cubic-bezier(.34,1.56,.64,1)}
.logo:hover .logo-gota{transform:rotate(15deg) scale(1.1)}

/* Nav links underline animado */
nav a:not(.nav-cta):not(.nav-user){position:relative}
nav a:not(.nav-cta):not(.nav-user)::after{
  content:'';position:absolute;bottom:3px;left:16px;right:16px;height:1.5px;
  background:var(--azul);transform:scaleX(0);transition:transform .25s ease;transform-origin:left;
}
nav a:not(.nav-cta):not(.nav-user):hover::after{transform:scaleX(1)}

/* Sec-eyebrow: línea que se dibuja */
.sec-eyebrow::after{animation:none}
.reveal .sec-eyebrow::after{
  transform:scaleX(0);transform-origin:left;
  animation:lineaDraw .6s ease-out forwards;animation-delay:.2s;
}
@keyframes lineaDraw{to{transform:scaleX(1)}}

/* Respeta accesibilidad: si el usuario prefiere menos movimiento */
@media (prefers-reduced-motion: reduce) {
  *,*::before,*::after{animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important}
}
</style>
</head>
<body>

<header>
  <a href="#inicio" class="logo"><span class="logo-gota">💧</span> Cuidemos el Agua</a>
  <nav>
    <a href="#problema">El problema</a>
    <a href="#galeria">Galería</a>
    <a href="#tips">Consejos</a>
    <a href="#contacto">Contacto</a>
    <?php if($logueado): ?>
      <span class="nav-user">👤 <?=e($_SESSION['nombre'])?></span>
      <?php if($es_admin): ?><a href="admin.php" class="nav-cta nav-admin-btn">⚙ Admin</a><?php endif; ?>
      <a href="?logout=1" style="color:var(--txt-soft);text-decoration:none;font-size:.83rem;padding:9px 14px">Salir</a>
    <?php else: ?>
      <a href="#" class="nav-cta" onclick="abrirLogin();return false">Iniciar sesión</a>
    <?php endif; ?>
  </nav>
</header>

<section id="inicio" class="hero">
  <div class="hero-bg">
    <img src="https://images.unsplash.com/photo-1439405326-8792dad05539?w=1800" alt="Agua cristalina" onerror="this.src='https://images.unsplash.com/photo-1506905925346-21bda4d32df4?w=1800'">
  </div>
  <div class="hero-content">
    <div class="hero-kicker">Vega de San Marcos · Iniciativa comunitaria</div>
    <h1>El <em>agua</em> es vida.</h1>
    <p class="hero-sub">Juntos podemos proteger el recurso más valioso de nuestra comunidad. Aprende, actúa y comparte tu historia.</p>
    <div class="hero-acciones">
      <a href="#galeria" class="btn-blanco">Ver galería →</a>
      <a href="#problema" class="btn-fantasma">¿Por qué actuar?</a>
    </div>
  </div>
</section>

<div class="cinta">
  <div class="cinta-item"><div class="cinta-num">150L</div><div class="cinta-label">desperdiciados al día</div></div>
  <div class="cinta-item"><div class="cinta-num">70%</div><div class="cinta-label">del cuerpo humano</div></div>
  <div class="cinta-item"><div class="cinta-num">2.2B</div><div class="cinta-label">sin agua potable</div></div>
  <div class="cinta-item"><div class="cinta-num">2050</div><div class="cinta-label">crisis prevista</div></div>
</div>

<hr class="full-line">
<div id="problema" class="sec reveal">
  <div class="sec-eyebrow">La situación</div>
  <div class="sec-titulo">¿Por qué actuar ahora?</div>
  <p class="sec-sub">Nuestra comunidad enfrenta amenazas reales que entre todos podemos frenar.</p>
  <div class="prob-grid reveal-stagger reveal">
    <div class="prob-card">
      <div class="prob-card-bg"><img src="https://images.unsplash.com/photo-1506905925346-21bda4d32df4?w=600" alt="" onerror="this.src='https://images.unsplash.com/photo-1441974231531-c6227db76b6e?w=600'"></div>
      <div class="prob-n">01</div>
      <div class="prob-ico">🚱</div>
      <h3>Escasez creciente</h3>
      <p>El agua potable se agota aceleradamente. El cambio climático y el mal uso en Vega de San Marcos ya son visibles año con año.</p>
    </div>
    <div class="prob-card">
      <div class="prob-card-bg"><img src="https://images.unsplash.com/photo-1559827260-dc66d52bef19?w=600" alt="" onerror="this.src='https://images.unsplash.com/photo-1518020382113-a7e8fc38eac9?w=600'"></div>
      <div class="prob-n">02</div>
      <div class="prob-ico">☣️</div>
      <h3>Contaminación</h3>
      <p>Ríos, pozos y manantiales locales afectados por residuos domésticos y agroquímicos que envenenan nuestra agua.</p>
    </div>
    <div class="prob-card">
      <div class="prob-card-bg"><img src="https://images.unsplash.com/photo-1470770841072-f978cf4d019e?w=600" alt="" onerror="this.src='https://images.unsplash.com/photo-1500534314209-a25ddb2bd429?w=600'"></div>
      <div class="prob-n">03</div>
      <div class="prob-ico">💸</div>
      <h3>Desperdicio diario</h3>
      <p>150 litros desperdiciados al día por familia. Fugas, malos hábitos, descuido — es dinero y vida que se pierde.</p>
    </div>
  </div>
</div>

<hr class="full-line">
<div id="galeria" class="galeria-bg">
  <div class="galeria-inner">
    <div class="galeria-head reveal">
      <div>
        <div class="sec-eyebrow">Nuestra comunidad</div>
        <div class="sec-titulo" style="margin-bottom:0">Galería fotográfica</div>
      </div>
      <?php if($logueado&&!$es_admin): ?>
        <button class="btn-proponer" onclick="abrirFoto()">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
          Proponer una foto
        </button>
      <?php elseif(!$logueado): ?>
        <button class="btn-proponer-bloqueo" onclick="abrirLogin()">
          🔒 Inicia sesión para proponer fotos
        </button>
      <?php endif; ?>
    </div>

    <?php if($msg_foto==='success'): ?>
      <div class="alerta alerta-ok" style="margin-bottom:30px">✅ ¡Foto enviada! El equipo la revisará y la publicará si es aprobada. Te avisaremos.</div>
    <?php elseif(in_array($msg_foto,['tipo_invalido','muy_grande','campos','error_db'])): ?>
      <div class="alerta alerta-err" style="margin-bottom:30px">
        <?php
          $errores = [
            'tipo_invalido'=>'⚠️ Solo se permiten imágenes JPG, PNG, GIF o WEBP.',
            'muy_grande'=>'⚠️ La imagen es muy pesada. El máximo es 4MB.',
            'campos'=>'⚠️ Completa el título y selecciona una foto.',
            'error_db'=>'❌ Error al guardar. Intenta de nuevo.'
          ];
          echo $errores[$msg_foto];
        ?>
      </div>
    <?php endif; ?>

    <div class="galeria-grid reveal-stagger reveal">
      <?php foreach($fotos as $foto): ?>
      <div class="foto-card">
        <img src="<?=e($foto['ruta'])?>" alt="<?=e($foto['titulo'])?>" loading="lazy">
        <?php if(!empty($foto['propuesto_por'])): ?>
          <div class="foto-autor">📷 <?=e($foto['propuesto_por'])?></div>
        <?php endif; ?>
        <div class="foto-meta">
          <h4><?=e($foto['titulo'])?></h4>
          <?php if(!empty($foto['descripcion'])): ?><p><?=e($foto['descripcion'])?></p><?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <?php if(!empty($mis_fotos)): ?>
    <div class="mis-fotos-wrap">
      <div class="sec-eyebrow">Mis propuestas</div>
      <div class="mis-fotos-grid">
        <?php foreach($mis_fotos as $mf):
          $est=$mf['estado']??'pendiente';
          $c=['pendiente'=>['chip-pend','⏳ Pendiente'],'aprobada'=>['chip-ok','✅ Aprobada'],'rechazada'=>['chip-rej','❌ Rechazada']];
          [$cls,$lbl]=$c[$est]??['chip-pend','⏳ Pendiente'];
        ?>
        <div class="mi-foto">
          <img src="<?=e($mf['ruta'])?>" alt="">
          <div class="mi-foto-info">
            <p><?=e($mf['titulo'])?></p>
            <span class="chip <?=$cls?>"><?=$lbl?></span>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<div class="impacto-bg">
  <div class="impacto-inner reveal">
    <div class="sec-eyebrow" style="color:var(--turquesa)">El impacto es real</div>
    <div class="sec-titulo" style="color:#fff">Lo que está en juego</div>
    <p class="sec-sub" style="color:rgba(255,255,255,.7)">Cifras que muestran por qué cada gota cuenta para Vega de San Marcos.</p>
    <div class="impacto-grid reveal-stagger reveal">
      <div class="impacto-card">
        <img src="https://images.unsplash.com/photo-1500534314209-a25ddb2bd429?w=600" alt="Sequía" onerror="this.src='https://images.unsplash.com/photo-1506905925346-21bda4d32df4?w=600'">
        <div class="impacto-card-txt"><div class="num">-40%</div><p>Nivel de manantiales en 10 años</p></div>
      </div>
      <div class="impacto-card">
        <img src="https://images.unsplash.com/photo-1559827260-dc66d52bef19?w=600" alt="Contaminación" onerror="this.src='https://images.unsplash.com/photo-1518020382113-a7e8fc38eac9?w=600'">
        <div class="impacto-card-txt"><div class="num">60%</div><p>De ríos locales con contaminación visible</p></div>
      </div>
      <div class="impacto-card">
        <img src="https://images.unsplash.com/photo-1441974231531-c6227db76b6e?w=600" alt="Comunidad" onerror="this.src='https://images.unsplash.com/photo-1470770841072-f978cf4d019e?w=600'">
        <div class="impacto-card-txt"><div class="num">+200</div><p>Familias que ya se sumaron al cambio</p></div>
      </div>
    </div>
  </div>
</div>

<div id="tips" class="sec reveal">
  <div class="sec-eyebrow">Acciones concretas</div>
  <div class="sec-titulo">¿Cómo puedes ayudar hoy?</div>
  <p class="sec-sub">Cambios pequeños que juntos suman un impacto enorme para Vega de San Marcos.</p>
  <div class="tips-grid reveal-stagger reveal">
    <div class="tip"><div class="tip-ico">🚰</div><h3>Cierra la llave</h3><p>Al lavarte los dientes cierra el grifo. Ahorras hasta 12 litros por minuto sin ningún esfuerzo.</p></div>
    <div class="tip"><div class="tip-ico">🔧</div><h3>Repara fugas</h3><p>Un grifo que gotea desperdicia 30 litros al día. Revisa tuberías y llaves al menos una vez al mes.</p></div>
    <div class="tip"><div class="tip-ico">🪣</div><h3>Usa cubeta</h3><p>Lavar el auto con manguera: 200L. Con cubeta: 20L. Mismo resultado, diez veces menos agua.</p></div>
    <div class="tip"><div class="tip-ico">🌧️</div><h3>Capta lluvia</h3><p>Recolecta agua de lluvia para regar plantas y huertos. Es gratuito y reduce tu consumo de red.</p></div>
    <div class="tip"><div class="tip-ico">🥗</div><h3>Come más plantas</h3><p>Producir 1 kg de carne requiere 15,000L de agua. Reducir su consumo tiene un impacto enorme.</p></div>
    <div class="tip"><div class="tip-ico">📢</div><h3>Difunde</h3><p>Comparte esta página con familia y amigos. Cada persona que aprende es un paso más hacia el cambio.</p></div>
  </div>
</div>

<hr class="full-line">
<div id="contacto" class="sec reveal">
  <div class="sec-eyebrow">Comunícate</div>
  <div class="sec-titulo" style="margin-bottom:52px">Escríbenos</div>
  <div class="contacto-grid">
    <div class="cinfo">
      <h3>¿Tienes ideas o quieres unirte?</h3>
      <p>Tu voz importa. Escríbenos y te responderemos en menos de 24 horas. Juntos hacemos más por nuestra comunidad.</p>
      <div class="dato"><span class="dato-ico">📍</span> Vega de San Marcos, México</div>
      <div class="dato"><span class="dato-ico">📧</span> yulennitellezyulls91@hotmail.com</div>
      <a href="https://wa.me/525583679002?text=Hola%2C%20vi%20su%20p%C3%A1gina%20Cuidemos%20el%20Agua%20y%20quisiera%20m%C3%A1s%20informaci%C3%B3n" target="_blank" class="dato" style="text-decoration:none;cursor:pointer">
        <span class="dato-ico">📱</span> 55 8367 9002 <span style="color:var(--turquesa);font-size:.75rem;font-weight:600;margin-left:4px">(WhatsApp →)</span>
      </a>
      <?php if(!$logueado): ?>
      <div style="margin-top:34px;padding:22px 26px;background:var(--azul-claro);border-radius:10px">
        <p style="font-size:.86rem;color:var(--azul-pro);margin-bottom:15px;font-weight:600">Regístrate para proponer fotos a la galería comunitaria</p>
        <button onclick="abrirLogin()" class="btn-proponer" style="background:var(--azul-pro)">Crear cuenta gratis →</button>
      </div>
      <?php endif; ?>
    </div>
    <div class="form-card">
      <?php if($msg_contacto==='success'): ?><div class="alerta alerta-ok">✅ Mensaje enviado. Te contactaremos pronto.</div><?php endif; ?>
      <?php if($msg_contacto==='error'||$msg_contacto==='campos'): ?><div class="alerta alerta-err">⚠️ <?=$msg_contacto==='campos'?'Completa todos los campos.':'Error al enviar. Intenta de nuevo.'?></div><?php endif; ?>
      <form method="POST" action="#contacto">
        <input type="hidden" name="accion" value="contacto">
        <div class="fg"><label>Tu nombre</label><input type="text" name="nombre" placeholder="Nombre completo" required value="<?=$logueado?e($_SESSION['nombre']):''?>"></div>
        <div class="fg"><label>Correo electrónico</label><input type="email" name="correo" placeholder="correo@ejemplo.com" required></div>
        <div class="fg"><label>Mensaje</label><textarea name="mensaje" placeholder="Escribe tu mensaje aquí..." required></textarea></div>
        <button type="submit" class="btn-enviar">Enviar mensaje →</button>
      </form>
    </div>
  </div>
</div>

<footer>
  <div class="footer-logo">💧 Cuidemos el Agua</div>
  <p>© 2026 · Vega de San Marcos · Todos los derechos reservados</p>
  <a href="#galeria" class="footer-cta">Ver galería →</a>
</footer>

<!-- MODAL PROPONER FOTO -->
<div class="modal-bg" id="mFoto">
  <div class="modal-caja">
    <button class="modal-cerrar" onclick="cerrarFoto()">✕</button>
    <div class="modal-ico">📷</div>
    <div class="modal-titulo">Proponer una foto</div>
    <div class="modal-sub">Elige una foto de tu galería. El equipo la revisará antes de publicarla en la página.</div>
    <form method="POST" action="#galeria" enctype="multipart/form-data" id="formFoto">
      <input type="hidden" name="accion" value="proponer_foto">
      <div class="fg">
        <label>Título de la foto *</label>
        <input type="text" name="foto_titulo" placeholder="Ej: Río limpio en primavera" required>
      </div>
      <div class="fg">
        <label>Foto desde tu dispositivo *</label>
        <div class="dropzone" id="dropzone">
          <input type="file" name="foto_archivo" id="inputArchivo" accept="image/jpeg,image/png,image/gif,image/webp" required onchange="mostrarPreview(this)">
          <div class="dropzone-ico">📁</div>
          <div class="dropzone-txt">Toca para elegir una foto</div>
          <div class="dropzone-sub">JPG, PNG, GIF o WEBP · máx. 4MB</div>
        </div>
        <div class="preview-archivo" id="previewBox">
          <button type="button" class="preview-quitar" onclick="quitarPreview()">✕</button>
          <img id="previewImg" src="" alt="vista previa">
        </div>
      </div>
      <div class="fg">
        <label>Descripción (opcional)</label>
        <textarea name="foto_descripcion" placeholder="¿Qué muestra esta foto? ¿Dónde fue tomada?"></textarea>
      </div>
      <button type="submit" class="btn-enviar" id="btnEnviarFoto">Enviar para revisión →</button>
    </form>
  </div>
</div>

<!-- MODAL LOGIN / REGISTRO -->
<div class="modal-bg" id="mLogin">
  <div class="modal-caja">
    <button class="modal-cerrar" onclick="cerrarLogin()">✕</button>
    <div class="tabs">
      <button class="tab-btn activo" onclick="tab('login',this)">Iniciar sesión</button>
      <button class="tab-btn" onclick="tab('registro',this)">Crear cuenta</button>
    </div>
    <div class="tab-panel activo" id="tp-login">
      <div class="modal-titulo" style="margin-bottom:6px">Bienvenido</div>
      <div class="modal-sub">Accede para proponer fotos a la galería comunitaria</div>
      <?php if($msg_login && !in_array($msg_login,['codigo_generado','pass_actualizada'])): ?><div class="alerta alerta-err"><?=e($msg_login)?></div><?php endif; ?>
      <form method="POST" action="#inicio">
        <input type="hidden" name="accion" value="login">
        <div class="fg"><label>Correo</label><input type="email" name="correo_login" placeholder="correo@ejemplo.com" required></div>
        <div class="fg"><label>Contraseña</label><input type="password" name="password_login" placeholder="••••••••" required></div>
        <button type="submit" class="btn-enviar">Entrar →</button>
      </form>
      <p style="text-align:center;margin-top:18px;font-size:.83rem">
        <a href="#" onclick="irOlvide();return false" style="color:var(--azul);text-decoration:none;font-weight:500">¿Olvidaste tu contraseña?</a>
      </p>
    </div>
    <div class="tab-panel" id="tp-registro">
      <div class="modal-titulo" style="margin-bottom:6px">Únete</div>
      <div class="modal-sub">Crea tu cuenta para participar en la galería</div>
      <form method="POST" action="#inicio">
        <input type="hidden" name="accion" value="registro">
        <div class="fg"><label>Nombre</label><input type="text" name="reg_nombre" placeholder="Tu nombre completo" required></div>
        <div class="fg"><label>Correo</label><input type="email" name="reg_correo" placeholder="correo@ejemplo.com" required></div>
        <div class="fg"><label>Contraseña</label><input type="password" name="reg_password" placeholder="Mínimo 6 caracteres" required minlength="6"></div>
        <button type="submit" class="btn-enviar">Registrarme →</button>
      </form>
    </div>
    <div class="tab-panel" id="tp-olvide">
      <div class="modal-titulo" style="margin-bottom:6px">Recuperar acceso</div>
      <div class="modal-sub">Escribe tu correo. El administrador generará un código que te compartirá para crear una contraseña nueva.</div>
      <?php if($msg_login==='codigo_generado'): ?>
        <div class="alerta alerta-ok">✅ Solicitud enviada. El administrador te compartirá un código de 6 caracteres para continuar.</div>
      <?php elseif($msg_login && !in_array($msg_login,['pass_actualizada'])): ?>
        <div class="alerta alerta-err"><?=e($msg_login)?></div>
      <?php endif; ?>
      <form method="POST" action="#inicio">
        <input type="hidden" name="accion" value="olvide_pass">
        <div class="fg"><label>Tu correo</label><input type="email" name="correo_recuperar" placeholder="correo@ejemplo.com" required></div>
        <button type="submit" class="btn-enviar">Solicitar código →</button>
      </form>
      <p style="text-align:center;margin-top:18px;font-size:.83rem">
        <a href="#" onclick="irCodigo();return false" style="color:var(--azul);text-decoration:none;font-weight:500">Ya tengo un código →</a>
      </p>
    </div>
    <div class="tab-panel" id="tp-codigo">
      <div class="modal-titulo" style="margin-bottom:6px">Nueva contraseña</div>
      <?php if($msg_login==='pass_actualizada'): ?>
        <div class="alerta alerta-ok">✅ Contraseña actualizada. Ya puedes iniciar sesión.</div>
      <?php else: ?>
        <div class="modal-sub">Escribe el código de 6 caracteres que te dio el administrador.</div>
      <?php endif; ?>
      <form method="POST" action="#inicio">
        <input type="hidden" name="accion" value="reset_con_codigo">
        <div class="fg"><label>Tu correo</label><input type="email" name="correo_reset" placeholder="correo@ejemplo.com" required></div>
        <div class="fg"><label>Código</label><input type="text" name="codigo_reset" placeholder="Ej: A1B2C3" required maxlength="6" style="text-transform:uppercase"></div>
        <div class="fg"><label>Nueva contraseña</label><input type="password" name="nueva_password" placeholder="Mínimo 6 caracteres" required minlength="6"></div>
        <button type="submit" class="btn-enviar">Actualizar contraseña →</button>
      </form>
    </div>
  </div>
</div>

<script>
function abrirFoto(){document.getElementById('mFoto').classList.add('abierto')}
function cerrarFoto(){document.getElementById('mFoto').classList.remove('abierto')}
function abrirLogin(){document.getElementById('mLogin').classList.add('abierto')}
function cerrarLogin(){document.getElementById('mLogin').classList.remove('abierto')}
document.getElementById('mFoto').addEventListener('click',function(e){if(e.target===this)cerrarFoto()})
document.getElementById('mLogin').addEventListener('click',function(e){if(e.target===this)cerrarLogin()})
function tab(id,btn){
  document.querySelectorAll('.tab-btn').forEach(b=>b.classList.remove('activo'))
  document.querySelectorAll('.tab-panel').forEach(p=>p.classList.remove('activo'))
  if(btn) btn.classList.add('activo')
  document.getElementById('tp-'+id).classList.add('activo')
}
function irOlvide(){tab('olvide',null)}
function irCodigo(){tab('codigo',null)}
<?php if($msg_login==='codigo_generado'): ?>document.addEventListener('DOMContentLoaded',function(){abrirLogin();tab('olvide',null)})<?php endif; ?>
<?php if($msg_login==='pass_actualizada'): ?>document.addEventListener('DOMContentLoaded',function(){abrirLogin();tab('codigo',null)})<?php endif; ?>
<?php if($msg_login && !in_array($msg_login,['codigo_generado','pass_actualizada'])): ?>document.addEventListener('DOMContentLoaded',abrirLogin)<?php endif; ?>
<?php if(in_array($msg_foto,['tipo_invalido','muy_grande','campos','error_db'])): ?>document.addEventListener('DOMContentLoaded',abrirFoto)<?php endif; ?>

function mostrarPreview(input){
  const archivo = input.files[0];
  if(!archivo) return;
  if(archivo.size > 4*1024*1024){
    alert('La imagen es muy pesada. El máximo es 4MB.');
    input.value = '';
    return;
  }
  const lector = new FileReader();
  lector.onload = function(e){
    document.getElementById('previewImg').src = e.target.result;
    document.getElementById('previewBox').style.display = 'block';
    document.getElementById('dropzone').style.display = 'none';
  };
  lector.readAsDataURL(archivo);
}
function quitarPreview(){
  document.getElementById('inputArchivo').value = '';
  document.getElementById('previewBox').style.display = 'none';
  document.getElementById('dropzone').style.display = 'block';
}
document.getElementById('formFoto').addEventListener('submit', function(){
  const btn = document.getElementById('btnEnviarFoto');
  btn.disabled = true;
  btn.textContent = 'Enviando...';
});

// ── ANIMACIONES AL HACER SCROLL ──
const observador = new IntersectionObserver((entradas) => {
  entradas.forEach(entrada => {
    if (entrada.isIntersecting) {
      entrada.target.classList.add('visible');
      observador.unobserve(entrada.target);
    }
  });
}, { threshold: 0.15, rootMargin: '0px 0px -40px 0px' });

document.querySelectorAll('.reveal').forEach(el => observador.observe(el));

// Barra de progreso de scroll sutil en el header
const barraProgreso = document.createElement('div');
barraProgreso.style.position = 'fixed';
barraProgreso.style.top = '0';
barraProgreso.style.left = '0';
barraProgreso.style.height = '3px';
barraProgreso.style.background = 'linear-gradient(90deg,#0a5fc4,#7ec1ff)';
barraProgreso.style.zIndex = '400';
barraProgreso.style.width = '0%';
barraProgreso.style.transition = 'width .1s ease-out';
document.body.appendChild(barraProgreso);
window.addEventListener('scroll', () => {
  const alto = document.documentElement.scrollHeight - window.innerHeight;
  const progreso = (window.scrollY / alto) * 100;
  barraProgreso.style.width = progreso + '%';
});
</script>
</body>
</html>