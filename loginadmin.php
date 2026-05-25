<?php
require_once __DIR__ . '/session_init.php';
require_once __DIR__ . '/db.php';

if (isset($_SESSION['admin_id'])) {
    header("Location: admin.php");
    exit;
}

$conn = db_connect();

$error   = '';
$mensaje = '';

// ============================================================
//  ACCIÓN: actualizar contraseña desde la herramienta de recuperación
// ============================================================
if (isset($_GET['accion']) && $_GET['accion'] === 'actualizar'
    && $_SERVER['REQUEST_METHOD'] === 'POST') {

    $correo_a  = trim($_POST['correo_act']    ?? '');
    $nueva_pwd = trim($_POST['nueva_pwd']     ?? '');
    $clave_adm = trim($_POST['clave_maestra'] ?? '');

    $CLAVE_MAESTRA = "tyt2024admin"; // Cámbiala antes de subir a producción

    if ($correo_a === '' || $nueva_pwd === '' || $clave_adm === '') {
        $error = "Completa todos los campos.";
    } elseif ($clave_adm !== $CLAVE_MAESTRA) {
        $error = "Clave maestra incorrecta.";
    } elseif (strlen($nueva_pwd) < 6) {
        $error = "La contraseña debe tener al menos 6 caracteres.";
    } else {
        $hash = password_hash($nueva_pwd, PASSWORD_BCRYPT);

        // Usamos CAST para evitar que la ñ cause problemas en el SET
        // El alias "clave" en el SELECT resuelve el problema de lectura
        $stmt = $conn->prepare(
            "UPDATE Administrador SET `contraseña` = ? WHERE correo = ?"
        );
        $stmt->bind_param("ss", $hash, $correo_a);
        $stmt->execute();

        if ($stmt->affected_rows > 0) {
            $mensaje = "Contraseña actualizada. Ya puedes iniciar sesión.";
        } else {
            $error = "No se encontró ningún administrador con ese correo.";
        }
        $stmt->close();
    }
}

// ============================================================
//  ACCIÓN: login normal
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_GET['accion'])) {
    $correo   = trim($_POST['correo']  ?? '');
    $password = $_POST['password']     ?? '';

    if ($correo === '' || $password === '') {
        $error = "Completa todos los campos.";
    } else {
        /*
         * FIX PRINCIPAL:
         * En lugar de SELECT `contraseña` (que PHP puede no leer bien
         * por el carácter ñ), usamos un ALIAS sin caracteres especiales:
         *   `contraseña` AS clave
         * Así fetch_assoc() devuelve $row['clave'] que PHP siempre lee bien,
         * sin depender del encoding del sistema operativo o de XAMPP.
         */
        $stmt = $conn->prepare(
            "SELECT id_admin, nombre, `contraseña` AS clave
             FROM Administrador
             WHERE correo = ?
             LIMIT 1"
        );
        $stmt->bind_param("s", $correo);
        $stmt->execute();
        $res   = $stmt->get_result();
        $admin = ($res instanceof mysqli_result) ? $res->fetch_assoc() : null;
        $stmt->close();

        if ($admin) {
            $pwd_en_bd   = $admin['clave']; // Accedemos por alias, sin ñ
            $autenticado = false;

            /*
             * FIX SECUNDARIO:
             * Detectar si la contraseña en BD es un hash bcrypt o texto plano.
             * Si alguien insertó el admin manualmente con texto plano (ej: "admin123"),
             * password_verify() siempre falla porque espera un hash $2y$...
             * Este bloque maneja ambos casos y convierte a hash automáticamente.
             */
            $es_bcrypt = (
                strlen($pwd_en_bd) >= 60 &&
                (substr($pwd_en_bd, 0, 4) === '$2y$' || substr($pwd_en_bd, 0, 4) === '$2b$')
            );

            if ($es_bcrypt) {
                // Contraseña ya está hasheada — verificación normal
                $autenticado = password_verify($password, $pwd_en_bd);
            } else {
                // Contraseña en texto plano — comparar directamente
                if ($password === $pwd_en_bd) {
                    $autenticado = true;
                    // Convertir a hash seguro automáticamente para futuros logins
                    $nuevo_hash = password_hash($password, PASSWORD_BCRYPT);
                    $su = $conn->prepare(
                        "UPDATE Administrador SET `contraseña` = ? WHERE id_admin = ?"
                    );
                    $su->bind_param("si", $nuevo_hash, $admin['id_admin']);
                    $su->execute();
                    $su->close();
                }
            }

            if ($autenticado) {
                try {
                    session_regenerate_id(true);
                } catch (Exception $e) {
                    // Continuar aunque falle en entornos viejos de XAMPP
                }
                $_SESSION['admin_id']     = $admin['id_admin'];
                $_SESSION['admin_nombre'] = $admin['nombre'];
                header("Location: admin.php");
                exit;
            }
        }

        $error = "Correo o contraseña incorrectos.";
    }
}

$conn->close();

$modo_actualizar = (isset($_GET['accion']) && $_GET['accion'] === 'actualizar');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Login Admin | TyT Products</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --blue:#0984e3; --dark:#2d3436; --bg:#f4f7f6; --red:#e74c3c; --green:#27ae60; }
        * { box-sizing:border-box; margin:0; padding:0; }
        body { font-family:'Segoe UI',sans-serif; background:var(--bg); min-height:100vh; display:flex; align-items:center; justify-content:center; padding:20px; }
        .login-card { background:white; padding:45px 40px; border-radius:18px; box-shadow:0 8px 32px rgba(0,0,0,.1); width:100%; max-width:420px; }
        .login-logo { text-align:center; margin-bottom:30px; }
        .login-logo i { font-size:44px; color:var(--blue); }
        .login-logo h2 { margin-top:10px; font-size:22px; color:var(--dark); }
        .login-logo p { color:#aaa; font-size:13px; margin-top:4px; }
        .form-group { margin-bottom:16px; }
        .form-group label { font-size:13px; font-weight:600; color:#555; display:block; margin-bottom:6px; }
        .form-group input { width:100%; padding:11px 14px; border:1px solid #ddd; border-radius:8px; font-size:14px; font-family:inherit; transition:.2s; }
        .form-group input:focus { outline:none; border-color:var(--blue); box-shadow:0 0 0 3px rgba(9,132,227,.1); }
        .btn-login { width:100%; padding:13px; background:var(--blue); color:white; border:none; border-radius:8px; font-size:15px; font-weight:600; cursor:pointer; margin-top:6px; transition:.2s; font-family:inherit; }
        .btn-login:hover { background:#0773c5; }
        .btn-green { background:var(--green); }
        .btn-green:hover { background:#219a52; }
        .alert-error   { background:#fdecea; color:#a93226; padding:12px 16px; border-radius:8px; margin-bottom:18px; font-size:13px; border-left:4px solid var(--red); }
        .alert-success { background:#eafaf1; color:#1e8449; padding:12px 16px; border-radius:8px; margin-bottom:18px; font-size:13px; border-left:4px solid var(--green); }
        .alert-info    { background:#e8f4fd; color:#1a6fa0; padding:12px 16px; border-radius:8px; margin-bottom:18px; font-size:12px; border-left:4px solid var(--blue); line-height:1.7; }
        .link-sec { display:block; text-align:center; margin-top:18px; font-size:13px; color:var(--blue); text-decoration:none; }
        .link-sec:hover { text-decoration:underline; }
    </style>
</head>
<body>
<div class="login-card">

    <div class="login-logo">
        <i class="fas fa-store"></i>
        <h2>TyT Panel</h2>
        <p><?= $modo_actualizar ? 'Actualizar contraseña' : 'Acceso de Administrador' ?></p>
    </div>

    <?php if ($error !== ''): ?>
        <div class="alert-error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if ($mensaje !== ''): ?>
        <div class="alert-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <?php if (!$modo_actualizar): ?>

        <form method="POST" autocomplete="off">
            <div class="form-group">
                <label><i class="fas fa-envelope"></i> Correo electrónico</label>
                <input type="email" name="correo"
                       placeholder="admin@gmail.com"
                       value="<?= htmlspecialchars($_POST['correo'] ?? '') ?>"
                       required autofocus>
            </div>
            <div class="form-group">
                <label><i class="fas fa-lock"></i> Contraseña</label>
                <input type="password" name="password" placeholder="••••••••" required>
            </div>
            <button type="submit" class="btn-login">
                <i class="fas fa-sign-in-alt"></i> Ingresar al Panel
            </button>
        </form>

        <a href="loginadmin.php?accion=actualizar" class="link-sec">
            <i class="fas fa-key"></i> ¿Problemas para entrar? Actualiza tu contraseña
        </a>

    <?php else: ?>

        <div class="alert-info">
            <i class="fas fa-shield-alt"></i>
            Ingresa el correo del admin, la nueva contraseña y la clave maestra:
            <b>tyt2024admin</b>
        </div>

        <form method="POST" action="loginadmin.php?accion=actualizar" autocomplete="off">
            <div class="form-group">
                <label><i class="fas fa-envelope"></i> Correo del administrador</label>
                <input type="email" name="correo_act"
                       placeholder="El correo con el que entras"
                       value="<?= htmlspecialchars($_POST['correo_act'] ?? '') ?>"
                       required autofocus>
            </div>
            <div class="form-group">
                <label><i class="fas fa-lock"></i> Nueva contraseña</label>
                <input type="password" name="nueva_pwd" placeholder="Mínimo 6 caracteres" required>
            </div>
            <div class="form-group">
                <label><i class="fas fa-key"></i> Clave maestra</label>
                <input type="password" name="clave_maestra" placeholder="••••••••" required>
            </div>
            <button type="submit" class="btn-login btn-green">
                <i class="fas fa-save"></i> Actualizar contraseña
            </button>
        </form>

        <a href="loginadmin.php" class="link-sec">
            <i class="fas fa-arrow-left"></i> Volver al login
        </a>

    <?php endif; ?>

</div>
</body>
</html>