<?php
require_once __DIR__ . '/session_init.php';
require_once __DIR__ . '/db.php';

$conn = db_connect();

$error = "";

/* =========================
   REGISTRO (con DUI)
========================= */
if (isset($_POST['registrar'])) {
    $nombre   = trim($_POST['nombre']   ?? '');
    $correo   = trim($_POST['correo']   ?? '');
    $password = $_POST['password']      ?? '';
    $dui      = trim($_POST['dui']      ?? '');
    $telefono = trim($_POST['telefono'] ?? '');
    $direccion= trim($_POST['direccion']?? '');

    if ($nombre === '' || $correo === '' || $password === '') {
        $error = "Nombre, correo y contraseña son obligatorios.";
    } elseif (strpos($correo, "@") === false) {
        $error = "El correo debe contener @.";
    } elseif (strlen($password) < 6) {
        $error = "La contraseña debe tener al menos 6 caracteres.";
    } else {
        // Verificar correo duplicado
        $chk = $conn->prepare("SELECT id_usuario FROM Usuario WHERE correo = ? LIMIT 1");
        $chk->bind_param("s", $correo);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            $error = "Ese correo ya está registrado.";
        } else {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $conn->prepare(
                "INSERT INTO Usuario (nombre, correo, `contraseña`, dui, telefono, direccion)
                 VALUES (?, ?, ?, ?, ?, ?)"
            );
            $stmt->bind_param("ssssss", $nombre, $correo, $hash, $dui, $telefono, $direccion);
            if ($stmt->execute()) {
                $_SESSION['id_usuario'] = $conn->insert_id;
                $_SESSION['nombre']     = $nombre;
                header("Location: index.php");
                exit;
            } else {
                $error = "Error al registrar: " . $stmt->error;
            }
            $stmt->close();
        }
        $chk->close();
    }
}

/* =========================
   LOGIN
========================= */
if (isset($_POST['login'])) {
    $correo   = trim($_POST['correo']   ?? '');
    $password = $_POST['password']      ?? '';

    if ($correo === '' || $password === '') {
        $error = "Completa todos los campos.";
    } else {
        $stmt = $conn->prepare(
            "SELECT id_usuario, nombre, `contraseña` AS clave
             FROM Usuario WHERE correo = ? LIMIT 1"
        );
        $stmt->bind_param("s", $correo);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user) {
            $clave_bd  = $user['clave'];
            $ok        = false;

            // Detectar si es hash bcrypt o texto plano (compatibilidad BD vieja)
            $es_hash = strlen($clave_bd) >= 60 &&
                       (substr($clave_bd,0,4)==='$2y$'||substr($clave_bd,0,4)==='$2b$');

            if ($es_hash) {
                $ok = password_verify($password, $clave_bd);
            } else {
                if ($password === $clave_bd) {
                    $ok = true;
                    // Migrar a hash seguro automáticamente
                    $nuevo_hash = password_hash($password, PASSWORD_BCRYPT);
                    $su = $conn->prepare("UPDATE Usuario SET `contraseña`=? WHERE id_usuario=?");
                    $su->bind_param("si", $nuevo_hash, $user['id_usuario']);
                    $su->execute(); $su->close();
                }
            }

            if ($ok) {
                $_SESSION['id_usuario'] = $user['id_usuario'];
                $_SESSION['nombre']     = $user['nombre'];
                header("Location: index.php");
                exit;
            } else {
                $error = "Correo o contraseña incorrectos.";
            }
        } else {
            $error = "Correo o contraseña incorrectos.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso | TyT Products</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --black:#1a1a1a; --white:#ffffff; --gray-bg:#f4f7f6; --border:#dddddd; --red:#e63946; --blue:#0984e3; }
        body { font-family:'Segoe UI',sans-serif; margin:0; background:var(--gray-bg); display:flex; justify-content:center; align-items:center; min-height:100vh; padding:20px; }
        .login-card { background:var(--white); width:100%; max-width:420px; padding:40px; border-radius:12px; box-shadow:0 5px 15px rgba(0,0,0,.08); text-align:center; }
        .login-card h2 { color:var(--black); margin-bottom:10px; font-size:26px; }
        .tabs { display:flex; margin-bottom:25px; border-bottom:2px solid #eee; }
        .tab { flex:1; padding:10px; cursor:pointer; color:#888; font-weight:600; transition:.3s; }
        .tab.active { color:var(--black); border-bottom:2px solid var(--black); }
        .form-group { text-align:left; margin-bottom:14px; }
        .form-group label { display:block; margin-bottom:5px; font-weight:600; color:#444; font-size:13px; }
        .form-group input { width:100%; padding:11px 12px; border:1px solid var(--border); border-radius:6px; box-sizing:border-box; outline:none; transition:.3s; font-family:inherit; font-size:14px; }
        .form-group input:focus { border-color:var(--black); }
        .form-group .hint { font-size:11px; color:#aaa; margin-top:3px; }
        .btn-block { width:100%; padding:13px; background:var(--black); color:var(--white); border:none; border-radius:6px; font-weight:bold; cursor:pointer; font-size:15px; margin-top:8px; transition:.3s; font-family:inherit; }
        .btn-block:hover { background:#333; transform:translateY(-1px); }
        .error-msg { background:#fff5f5; color:var(--red); padding:10px 14px; border-radius:6px; margin-bottom:18px; font-size:13px; border:1px solid #fed7d7; text-align:left; }
        #formRegistro { display:none; }
        .back-link { display:block; margin-top:20px; color:#666; text-decoration:none; font-size:13px; transition:.3s; }
        .back-link:hover { color:var(--black); }
        .grid-2 { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
    </style>
</head>
<body>
<div class="login-card">
    <a href="index.php" style="text-decoration:none;color:var(--black);font-weight:800;font-size:22px;display:block;margin-bottom:20px;">TyT Products</a>

    <div class="tabs">
        <div class="tab active" id="tabLogin" onclick="toggleForm('login')">Iniciar Sesión</div>
        <div class="tab" id="tabRegistro" onclick="toggleForm('registro')">Crear Cuenta</div>
    </div>

    <?php if ($error !== ''): ?>
        <div class="error-msg"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <!-- LOGIN -->
    <form id="formLogin" method="POST" autocomplete="off">
        <div class="form-group">
            <label>Correo electrónico</label>
            <input type="email" name="correo" placeholder="ejemplo@correo.com" required autofocus>
        </div>
        <div class="form-group">
            <label>Contraseña</label>
            <input type="password" name="password" placeholder="••••••••" required>
        </div>
        <button type="submit" name="login" class="btn-block">Entrar</button>
    </form>

    <!-- REGISTRO (con DUI) -->
    <form id="formRegistro" method="POST" autocomplete="off">
        <div class="form-group">
            <label>Nombre completo *</label>
            <input type="text" name="nombre" placeholder="Tu nombre completo" required>
        </div>
        <div class="grid-2">
            <div class="form-group">
                <label>Correo electrónico *</label>
                <input type="email" name="correo" placeholder="ejemplo@correo.com" required>
            </div>
            <div class="form-group">
                <label>DUI</label>
                <input type="text" name="dui" placeholder="01234567-8" maxlength="20">
                <div class="hint">Opcional pero recomendado</div>
            </div>
        </div>
        <div class="form-group">
            <label>Contraseña * <span style="color:#aaa;font-weight:400;font-size:11px;">(mínimo 6 caracteres)</span></label>
            <input type="password" name="password" placeholder="Crea una clave segura" required minlength="6">
        </div>
        <div class="grid-2">
            <div class="form-group">
                <label>Teléfono</label>
                <input type="tel" name="telefono" placeholder="7777-7777">
            </div>
            <div class="form-group">
                <label>Dirección</label>
                <input type="text" name="direccion" placeholder="Tu dirección">
            </div>
        </div>
        <button type="submit" name="registrar" class="btn-block">Registrarme</button>
    </form>

    <a href="index.php" class="back-link">← Volver a la tienda</a>
</div>

<script>
function toggleForm(tipo) {
    var fl = document.getElementById('formLogin');
    var fr = document.getElementById('formRegistro');
    var tl = document.getElementById('tabLogin');
    var tr = document.getElementById('tabRegistro');
    if (tipo === 'login') {
        fl.style.display = 'block'; fr.style.display = 'none';
        tl.classList.add('active'); tr.classList.remove('active');
    } else {
        fl.style.display = 'none'; fr.style.display = 'block';
        tl.classList.remove('active'); tr.classList.add('active');
    }
}
// Si hubo error en registro, mostrar esa pestaña automáticamente
<?php if ($error && isset($_POST['registrar'])): ?>
toggleForm('registro');
<?php endif; ?>
</script>
</body>
</html>