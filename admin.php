<?php
require_once __DIR__ . '/session_init.php';
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: loginadmin.php");
    exit;
}

$conn = db_connect();

$accion = isset($_GET['accion']) ? trim((string) $_GET['accion']) : 'listar';
/* ?accion= o ?accion sin valor dejaba $accion vacío y el panel no pintaba ninguna vista */
if ($accion === '') {
    $accion = 'listar';
}

// ============================================================
//  AJAX — BUSCAR PRODUCTOS (autocomplete)
// ============================================================
if ($accion === 'buscar_productos_ajax') {
    header('Content-Type: application/json; charset=utf-8');
    $q      = trim($_GET['q'] ?? '');
    if ($q === '') { echo json_encode([]); exit; }
    $q_like = '%' . $q . '%';
    $stmt   = $conn->prepare(
        "SELECT id_Producto, nombre, precio, stock FROM Producto
         WHERE nombre LIKE ? AND stock > 0 ORDER BY nombre ASC LIMIT 8"
    );
    $stmt->bind_param("s", $q_like);
    $stmt->execute();
    $res = $stmt->get_result();
    $out = [];
    while ($r = $res->fetch_assoc()) {
        $out[] = ['id' => (int)$r['id_Producto'], 'nombre' => $r['nombre'],
                  'precio' => (float)$r['precio'], 'stock'  => (int)$r['stock']];
    }
    $stmt->close();
    echo json_encode($out);
    exit;
}

// ============================================================
//  AJAX — BUSCAR USUARIOS REGISTRADOS (autocomplete cliente)
// ============================================================
if ($accion === 'buscar_usuarios_ajax') {
    header('Content-Type: application/json; charset=utf-8');
    $q = trim($_GET['q'] ?? '');
    if ($q === '') { echo json_encode([]); exit; }
    $q_like = '%' . $q . '%';
    $stmt   = $conn->prepare(
        "SELECT id_usuario, nombre, correo, dui, telefono
         FROM Usuario
         WHERE nombre LIKE ?
         ORDER BY nombre ASC LIMIT 8"
    );
    $stmt->bind_param("s", $q_like);
    $stmt->execute();
    $res = $stmt->get_result();
    $out = [];
    while ($r = $res->fetch_assoc()) {
        $out[] = ['id'       => (int)$r['id_usuario'],
                  'nombre'   => $r['nombre'],
                  'correo'   => $r['correo'],
                  'dui'      => $r['dui'] ?? '',
                  'telefono' => $r['telefono'] ?? ''];
    }
    $stmt->close();
    echo json_encode($out);
    exit;
}

// ============================================================
//  AJAX — VERIFICAR NUEVOS PEDIDOS PENDIENTES
//  Devuelve la cantidad de pedidos con estado 'Pendiente' y el
//  id del más reciente, para que el front detecte cambios.
// ============================================================
if ($accion === 'check_nuevos_pedidos_ajax') {
    header('Content-Type: application/json; charset=utf-8');
    $res = $conn->query(
        "SELECT COUNT(*) AS total, MAX(id_pedido) AS ultimo_id
         FROM Pedido WHERE estado_pedido = 'Pendiente'"
    );
    $row = $res->fetch_assoc();
    echo json_encode([
        'total'    => (int)$row['total'],
        'ultimo_id'=> (int)$row['ultimo_id'],
    ]);
    exit;
}

// ============================================================
//  IMPRIMIR RECIBO (ventana independiente, sin sidebar)
// ============================================================
if ($accion === 'imprimir_recibo' && isset($_GET['id'])) {
    $id_venta = intval($_GET['id']);

    $stmt = $conn->prepare(
        "SELECT dp.cantidad, dp.precioUnitario, dp.subtotal, p.nombre
         FROM DetallePedido dp
         INNER JOIN Producto p ON dp.id_producto = p.id_Producto
         WHERE dp.id_pedido = ?"
    );
    $stmt->bind_param("i", $id_venta);
    $stmt->execute();
    $detalles = $stmt->get_result();

    $stmt2 = $conn->prepare(
        "SELECT DATE_FORMAT(pe.fecha_pedido,'%d/%m/%Y %H:%i') AS fecha,
                pe.total, pe.estado_pedido, pe.tipo_venta, pe.direccionEnvio,
                pe.cliente_tipo, pe.nombre_cliente, pe.dui_cliente,
                pe.telefono_cliente, pe.correo_cliente,
                COALESCE(u.nombre,'') AS u_nombre,
                COALESCE(u.dui,'')   AS u_dui,
                COALESCE(u.telefono,'') AS u_tel,
                COALESCE(pa.metodo_pago,'No especificado') AS metodo_pago
         FROM Pedido pe
         LEFT JOIN Usuario u  ON pe.id_usuario = u.id_usuario
         LEFT JOIN Pago pa    ON pe.id_pedido  = pa.id_pedido
         WHERE pe.id_pedido = ?"
    );
    $stmt2->bind_param("i", $id_venta);
    $stmt2->execute();
    $cab = $stmt2->get_result()->fetch_assoc();
    $stmt2->close();
    if (!$cab) {
        http_response_code(404);
        echo 'Pedido no encontrado.';
        exit;
    }

    $cabClienteTipo = $cab['cliente_tipo'] ?? 'registrado';
    $cabTipoVenta   = $cab['tipo_venta'] ?? 'domicilio';

    $cli_nombre = ($cabClienteTipo === 'manual') ? $cab['nombre_cliente'] : $cab['u_nombre'];
    $cli_dui    = ($cabClienteTipo === 'manual') ? $cab['dui_cliente']    : $cab['u_dui'];
    $cli_tel    = ($cabClienteTipo === 'manual') ? $cab['telefono_cliente']: $cab['u_tel'];

    // ── Renderizar recibo imprimible ──
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Recibo #<?= $id_venta ?> — TyT Products</title>
    <style>
        @media print {
            .no-print { display: none !important; }
            body { margin: 0; }
        }
        * { box-sizing: border-box; }
        body { font-family: 'Courier New', monospace; background: #f5f5f5; display: flex; justify-content: center; padding: 30px 10px; }
        .ticket { background: white; width: 360px; padding: 28px 24px; border: 1px dashed #ccc; border-radius: 4px; }
        .ticket .logo { text-align: center; font-size: 22px; font-weight: 900; letter-spacing: 2px; margin-bottom: 4px; }
        .ticket .sub { text-align: center; font-size: 11px; color: #777; margin-bottom: 16px; }
        .sep { border: none; border-top: 1px dashed #ccc; margin: 12px 0; }
        .row { display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 4px; }
        .row.bold { font-weight: bold; }
        .label { color: #666; font-size: 11px; text-transform: uppercase; letter-spacing: .5px; }
        .items thead th { font-size: 11px; color: #888; text-transform: uppercase; letter-spacing: .3px; padding: 5px 0; }
        .items { width: 100%; border-collapse: collapse; }
        .items td { font-size: 12px; padding: 4px 0; vertical-align: top; }
        .items td:last-child { text-align: right; }
        .total-row { display: flex; justify-content: space-between; font-size: 17px; font-weight: 900; padding-top: 8px; }
        .footer { text-align: center; font-size: 11px; color: #999; margin-top: 16px; }
        .btn-print { display: block; width: 100%; padding: 12px; background: #0984e3; color: white; border: none; border-radius: 6px; font-size: 15px; font-weight: bold; cursor: pointer; margin-top: 20px; font-family: inherit; }
    </style>
</head>
<body>
<div class="ticket">
    <div class="logo">TyT Products</div>
    <div class="sub">Repuestos para motos · El Salvador</div>
    <hr class="sep">

    <p class="label">Recibo de venta</p>
    <div class="row"><span>N° Pedido:</span><span><b>#<?= $id_venta ?></b></span></div>
    <div class="row"><span>Fecha:</span><span><?= htmlspecialchars($cab['fecha']) ?></span></div>
    <div class="row"><span>Estado:</span><span><?= htmlspecialchars($cab['estado_pedido']) ?></span></div>
    <div class="row"><span>Método de pago:</span><span><?= htmlspecialchars($cab['metodo_pago']) ?></span></div>
    <div class="row"><span>Tipo de venta:</span><span><?= $cabTipoVenta === 'local' ? 'Venta en local' : 'Envío a domicilio' ?></span></div>

    <hr class="sep">
    <p class="label">Cliente</p>
    <div class="row"><span>Nombre:</span><span><?= htmlspecialchars($cli_nombre ?: '—') ?></span></div>
    <?php if ($cli_dui): ?>
    <div class="row"><span>DUI:</span><span><?= htmlspecialchars($cli_dui) ?></span></div>
    <?php endif; ?>
    <?php if ($cli_tel): ?>
    <div class="row"><span>Teléfono:</span><span><?= htmlspecialchars($cli_tel) ?></span></div>
    <?php endif; ?>
    <?php if ($cabTipoVenta === 'domicilio' && !empty($cab['direccionEnvio'])): ?>
    <div class="row"><span>Dirección:</span><span style="max-width:200px;text-align:right;"><?= htmlspecialchars($cab['direccionEnvio']) ?></span></div>
    <?php endif; ?>

    <hr class="sep">
    <p class="label">Productos</p>
    <table class="items">
        <thead><tr><th style="text-align:left;">Producto</th><th>Cant.</th><th>P.Unit</th><th>Sub.</th></tr></thead>
        <tbody>
            <?php while ($d = $detalles->fetch_assoc()): ?>
            <tr>
                <td><?= htmlspecialchars($d['nombre']) ?></td>
                <td style="text-align:center;"><?= $d['cantidad'] ?></td>
                <td style="text-align:right;">$<?= number_format($d['precioUnitario'], 2) ?></td>
                <td>$<?= number_format($d['subtotal'], 2) ?></td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>

    <hr class="sep">
    <div class="total-row">
        <span>TOTAL:</span>
        <span>$<?= number_format($cab['total'], 2) ?></span>
    </div>
    <hr class="sep">
    <div class="footer">
        ¡Gracias por su compra!<br>
        TyT Products — <?= date('Y') ?>
    </div>

    <button class="btn-print no-print" onclick="window.print()">
        🖨️ Imprimir recibo
    </button>
</div>
<script>
    // Auto-abrir diálogo de impresión
    window.addEventListener('load', function () {
        // Pequeña demora para que el navegador renderice antes de imprimir
        setTimeout(function () { window.print(); }, 400);
    });
</script>
</body>
</html>
    <?php
    $stmt->close();
    exit;
}

// ============================================================
//  LOGOUT
// ============================================================
if ($accion == "logout") {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $p['path'], $p['domain'] ?? '',
            !empty($p['secure']), !empty($p['httponly'])
        );
    }
    session_destroy();
    header("Location: loginadmin.php");
    exit;
}

// ============================================================
//  ELIMINAR PRODUCTO
// ============================================================
if ($accion == "eliminar" && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $stmt = $conn->prepare("DELETE FROM Producto WHERE id_Producto = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();
    header("Location: admin.php");
    exit;
}

// ============================================================
//  GUARDAR / EDITAR PRODUCTO
// ============================================================
if (isset($_POST['guardar_producto'])) {
    $id          = intval($_POST['id_producto']);
    $nombre      = trim($_POST['nombre']);
    $descripcion = trim($_POST['descripcion'] ?? '');
    $precio      = floatval($_POST['precio']);
    $stock       = intval($_POST['stock']);
    $categoria   = intval($_POST['categoria']);

    if ($nombre === '' || $precio <= 0) {
        $_SESSION['error_producto'] = "El nombre y un precio mayor a 0 son obligatorios.";
        header("Location: " . ($id > 0 ? "admin.php?accion=editar&id=$id" : "admin.php?accion=crear"));
        exit;
    }

    $nombre_img = $_POST['imagen_actual'] ?? "default.jpg";
    if (isset($_FILES['imagen']) && $_FILES['imagen']['error'] === UPLOAD_ERR_OK && $_FILES['imagen']['name'] !== '') {
        $infoImg = getimagesize($_FILES['imagen']['tmp_name']);
        if ($infoImg === false) {
            $_SESSION['error_imagen'] = "El archivo no es una imagen válida.";
            header("Location: " . ($id > 0 ? "admin.php?accion=editar&id=$id" : "admin.php?accion=crear"));
            exit;
        }
        $tipos_ok  = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
        $mime_real = $infoImg['mime'];
        if (!isset($tipos_ok[$mime_real])) {
            $_SESSION['error_imagen'] = "Tipo no permitido. Usa JPG, PNG, WEBP o GIF.";
            header("Location: " . ($id > 0 ? "admin.php?accion=editar&id=$id" : "admin.php?accion=crear"));
            exit;
        }
        $carpeta = __DIR__ . DIRECTORY_SEPARATOR . "imagenes" . DIRECTORY_SEPARATOR;
        if (!is_dir($carpeta)) mkdir($carpeta, 0755, true);
        $nombre_img = time() . '_' . bin2hex(random_bytes(6)) . '.' . $tipos_ok[$mime_real];
        if (!move_uploaded_file($_FILES['imagen']['tmp_name'], $carpeta . $nombre_img)) {
            $_SESSION['error_imagen'] = "No se pudo guardar la imagen.";
            header("Location: " . ($id > 0 ? "admin.php?accion=editar&id=$id" : "admin.php?accion=crear"));
            exit;
        }
    }

    if ($id > 0) {
        $stmt = $conn->prepare("UPDATE Producto SET nombre=?,descripcion=?,precio=?,stock=?,imagen=?,id_categoria=? WHERE id_Producto=?");
        $stmt->bind_param("ssdisii", $nombre, $descripcion, $precio, $stock, $nombre_img, $categoria, $id);
    } else {
        $stmt = $conn->prepare("INSERT INTO Producto (nombre,descripcion,precio,stock,imagen,id_categoria) VALUES (?,?,?,?,?,?)");
        $stmt->bind_param("ssdisi", $nombre, $descripcion, $precio, $stock, $nombre_img, $categoria);
    }
    if (!$stmt->execute()) {
        $_SESSION['error_producto'] = "Error en BD: " . $stmt->error;
        $stmt->close();
        header("Location: " . ($id > 0 ? "admin.php?accion=editar&id=$id" : "admin.php?accion=crear"));
        exit;
    }
    $stmt->close();
    header("Location: admin.php"); exit;
}

// ============================================================
//  GUARDAR CATEGORIA
// ============================================================
if (isset($_POST['guardar_categoria'])) {
    $nombre_cat = trim($_POST['nombre_cat']);
    $desc_cat   = trim($_POST['descripcion_cat'] ?? '');
    if ($nombre_cat !== '') {
        $stmt = $conn->prepare("INSERT INTO Categoria (nombre, descripcion) VALUES (?, ?)");
        $stmt->bind_param("ss", $nombre_cat, $desc_cat);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: admin.php"); exit;
}

// ============================================================
//  ACTUALIZAR ESTADO VENTA
// ============================================================
if (isset($_POST['actualizar_pago'])) {
    $id_p         = intval($_POST['id_pedido']);
    $nuevo_estado = trim($_POST['estado']);
    $estados_ok   = ['Pendiente','Aprobado','Cancelado'];
    if (in_array($nuevo_estado, $estados_ok)) {
        $stmt = $conn->prepare("UPDATE Pedido SET estado_pedido=? WHERE id_pedido=?");
        $stmt->bind_param("si", $nuevo_estado, $id_p);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: admin.php?accion=ventas"); exit;
}

// ============================================================
//  USUARIOS — ELIMINAR
// ============================================================
if ($accion == "eliminar_usuario" && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $stmt = $conn->prepare("DELETE FROM Usuario WHERE id_usuario = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();
    header("Location: admin.php?accion=usuarios"); exit;
}

// ============================================================
//  USUARIOS — CREAR / EDITAR (con DUI)
// ============================================================
if (isset($_POST['guardar_usuario'])) {
    $id_u       = intval($_POST['id_usuario']);
    $nombre_u   = trim($_POST['nombre_u']);
    $correo_u   = trim($_POST['correo_u']);
    $dui_u      = trim($_POST['dui_u']       ?? '');
    $password_u = $_POST['password_u']        ?? '';
    $tel_u      = trim($_POST['telefono_u']  ?? '');
    $dir_u      = trim($_POST['direccion_u'] ?? '');

    if ($nombre_u === '' || $correo_u === '') {
        $_SESSION['error_usuario'] = "Nombre y correo son obligatorios.";
        $dest = ($id_u > 0) ? "admin.php?accion=editar_usuario&id=$id_u" : "admin.php?accion=crear_usuario";
        header("Location: $dest"); exit;
    }

    if ($id_u > 0) {
        if ($password_u !== '') {
            $hash = password_hash($password_u, PASSWORD_BCRYPT);
            $stmt = $conn->prepare("UPDATE Usuario SET nombre=?,correo=?,`contraseña`=?,dui=?,telefono=?,direccion=? WHERE id_usuario=?");
            $stmt->bind_param("ssssssi", $nombre_u,$correo_u,$hash,$dui_u,$tel_u,$dir_u,$id_u);
        } else {
            $stmt = $conn->prepare("UPDATE Usuario SET nombre=?,correo=?,dui=?,telefono=?,direccion=? WHERE id_usuario=?");
            $stmt->bind_param("sssssi", $nombre_u,$correo_u,$dui_u,$tel_u,$dir_u,$id_u);
        }
    } else {
        if ($password_u === '') {
            $_SESSION['error_usuario'] = "La contraseña es obligatoria al crear un usuario.";
            header("Location: admin.php?accion=crear_usuario"); exit;
        }
        $hash = password_hash($password_u, PASSWORD_BCRYPT);
        $stmt = $conn->prepare("INSERT INTO Usuario (nombre,correo,`contraseña`,dui,telefono,direccion) VALUES (?,?,?,?,?,?)");
        $stmt->bind_param("ssssss", $nombre_u,$correo_u,$hash,$dui_u,$tel_u,$dir_u);
    }
    if (!$stmt->execute()) {
        $_SESSION['error_usuario'] = "Error en BD: " . $stmt->error
            . (strpos($stmt->error,'Duplicate') !== false ? " — Correo ya registrado." : "");
        $dest = ($id_u > 0) ? "admin.php?accion=editar_usuario&id=$id_u" : "admin.php?accion=crear_usuario";
        $stmt->close(); header("Location: $dest"); exit;
    }
    $stmt->close();
    header("Location: admin.php?accion=usuarios"); exit;
}

// ============================================================
//  REGISTRAR VENTA DESDE ADMIN
// ============================================================
if (isset($_POST['guardar_venta_admin'])) {

    $cliente_tipo = trim($_POST['cliente_tipo'] ?? 'registrado');
    $tipo_venta   = trim($_POST['tipo_venta']   ?? 'domicilio');
    $metodo_p     = trim($_POST['metodo_p']     ?? 'Efectivo');
    $estado_p     = 'Aprobado';

    $metodos_domicilio = ['Transferencia','Contra entrega','Efectivo'];
    $metodos_local     = ['Transferencia','Efectivo'];
    $metodos_ok        = ($tipo_venta === 'local') ? $metodos_local : $metodos_domicilio;
    if (!in_array($metodo_p, $metodos_ok)) {
        $_SESSION['error_venta'] = "Método de pago no permitido para este tipo de venta.";
        header("Location: admin.php?accion=registrar_venta"); exit;
    }

    $id_usuario_v      = 0;
    $nombre_cliente_v  = '';
    $dui_cliente_v     = '';
    $telefono_cliente_v= '';
    $correo_cliente_v  = '';
    $dir_cliente_v     = '';

    if ($cliente_tipo === 'registrado') {
        $id_usuario_v = intval($_POST['id_usuario_v'] ?? 0);
        if ($id_usuario_v <= 0) {
            $_SESSION['error_venta'] = "Selecciona un cliente registrado.";
            header("Location: admin.php?accion=registrar_venta"); exit;
        }
    } else {
        $nombre_cliente_v   = trim($_POST['cli_nombre']   ?? '');
        $dui_cliente_v      = trim($_POST['cli_dui']      ?? '');
        $telefono_cliente_v = trim($_POST['cli_telefono'] ?? '');
        $correo_cliente_v   = trim($_POST['cli_correo']   ?? '');
        $dir_cliente_v      = trim($_POST['cli_direccion'] ?? '');
        if ($nombre_cliente_v === '') {
            $_SESSION['error_venta'] = "El nombre del cliente es obligatorio.";
            header("Location: admin.php?accion=registrar_venta"); exit;
        }
    }

    if ($tipo_venta === 'domicilio') {
        $direccion_v = trim($_POST['direccion_v'] ?? '');
        if ($direccion_v === '') {
            $_SESSION['error_venta'] = "La dirección de envío es obligatoria para envío a domicilio.";
            header("Location: admin.php?accion=registrar_venta"); exit;
        }
    } else {
        $direccion_v = '';
    }

    $prods_ids  = $_POST['prod_id']       ?? [];
    $prods_cant = $_POST['prod_cantidad'] ?? [];
    $ids_validos = []; $cant_validos = [];
    foreach ($prods_ids as $i => $raw_id) {
        if (intval($raw_id) > 0) {
            $ids_validos[]  = $raw_id;
            $cant_validos[] = $prods_cant[$i] ?? 1;
        }
    }
    if (empty($ids_validos)) {
        $_SESSION['error_venta'] = "Agrega al menos un producto a la venta.";
        header("Location: admin.php?accion=registrar_venta"); exit;
    }

    $conn->begin_transaction();
    try {
        $items = []; $total = 0.0;
        foreach ($ids_validos as $i => $raw_id) {
            $prod_id = intval($raw_id);
            $cant    = intval($cant_validos[$i] ?? 0);
            if ($prod_id <= 0 || $cant <= 0) continue;

            $sp = $conn->prepare("SELECT precio, stock, nombre FROM Producto WHERE id_Producto = ? LIMIT 1");
            $sp->bind_param("i", $prod_id); $sp->execute();
            $pd = $sp->get_result()->fetch_assoc(); $sp->close();

            if (!$pd)              throw new Exception("Producto ID $prod_id no existe.");
            if ($pd['stock'] < $cant) throw new Exception("Stock insuficiente para \"{$pd['nombre']}\". Disponible: {$pd['stock']}, solicitado: $cant.");

            $subtotal = round($pd['precio'] * $cant, 2);
            $total   += $subtotal;
            $items[]  = ['id'=>$prod_id,'cant'=>$cant,'precio'=>$pd['precio'],'subtotal'=>$subtotal];
        }
        if (empty($items)) throw new Exception("No hay productos válidos.");

        $id_u_null = ($cliente_tipo === 'registrado') ? $id_usuario_v : null;

        if ($cliente_tipo === 'registrado') {
            $sp = $conn->prepare(
                "INSERT INTO Pedido
                 (total, tipo_venta, direccionEnvio, estado_pedido,
                  id_usuario, cliente_tipo,
                  nombre_cliente, dui_cliente, telefono_cliente, correo_cliente, direccion_cliente)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $sp->bind_param(
                "dsssissssss",
                $total,
                $tipo_venta,
                $direccion_v,
                $estado_p,
                $id_u_null,
                $cliente_tipo,
                $nombre_cliente_v,
                $dui_cliente_v,
                $telefono_cliente_v,
                $correo_cliente_v,
                $dir_cliente_v
            );
        } else {
            $sp = $conn->prepare(
                "INSERT INTO Pedido
                 (total, tipo_venta, direccionEnvio, estado_pedido,
                  id_usuario, cliente_tipo,
                  nombre_cliente, dui_cliente, telefono_cliente, correo_cliente, direccion_cliente)
                 VALUES (?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, ?)"
            );
            $sp->bind_param(
                "dssssssss",
                $total,
                $tipo_venta,
                $direccion_v,
                $estado_p,
                $cliente_tipo,
                $nombre_cliente_v,
                $dui_cliente_v,
                $telefono_cliente_v,
                $correo_cliente_v,
                $dir_cliente_v
            );
        }
        $sp->execute();
        $id_venta = $conn->insert_id;
        $sp->close();

        foreach ($items as $item) {
            $sp = $conn->prepare("INSERT INTO DetallePedido (cantidad,precioUnitario,subtotal,id_pedido,id_producto) VALUES (?,?,?,?,?)");
            $sp->bind_param("iddii", $item['cant'],$item['precio'],$item['subtotal'],$id_venta,$item['id']);
            $sp->execute(); $sp->close();

            $sp = $conn->prepare("UPDATE Producto SET stock = stock - ? WHERE id_Producto = ?");
            $sp->bind_param("ii", $item['cant'], $item['id']);
            $sp->execute(); $sp->close();
        }

        $sp = $conn->prepare("INSERT INTO Pago (monto, metodo_pago, estado_pago, id_pedido) VALUES (?, ?, 'Aprobado', ?)");
        $sp->bind_param("dsi", $total, $metodo_p, $id_venta);
        $sp->execute(); $sp->close();

        $conn->commit();
        header("Location: admin.php?accion=ventas"); exit;

    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error_venta'] = $e->getMessage();
        header("Location: admin.php?accion=registrar_venta"); exit;
    }
}

// ============================================================
//  CONTADORES DASHBOARD
// ============================================================
$totalProd   = $conn->query("SELECT COUNT(*) as t FROM Producto")->fetch_assoc()['t'];
$totalCat    = $conn->query("SELECT COUNT(*) as t FROM Categoria")->fetch_assoc()['t'];
$ventasPend  = $conn->query("SELECT COUNT(*) as t FROM Pedido WHERE estado_pedido='Pendiente'")->fetch_assoc()['t'];
$totalUsers  = $conn->query("SELECT COUNT(*) as t FROM Usuario")->fetch_assoc()['t'];

// ── ALERTA STOCK BAJO: umbral 15 unidades ──
$stockBajo = $conn->query("SELECT nombre, stock FROM Producto WHERE stock < 15 ORDER BY stock ASC");

// Último id de pedido pendiente para inicializar el polling
$ultimoPedidoActual = $conn->query(
    "SELECT COALESCE(MAX(id_pedido),0) AS uid FROM Pedido WHERE estado_pedido='Pendiente'"
)->fetch_assoc()['uid'];

$err_img = ''; $err_prod = ''; $err_user = ''; $err_venta = '';
foreach (['error_imagen'=>&$err_img,'error_producto'=>&$err_prod,
          'error_usuario'=>&$err_user,'error_venta'=>&$err_venta] as $k=>&$v) {
    if (isset($_SESSION[$k])) { $v = $_SESSION[$k]; unset($_SESSION[$k]); }
}
unset($v);

// Novedades
if ($accion == "novedades") {
    $masVendido = $conn->query("SELECT p.nombre, SUM(dp.cantidad) AS tv FROM DetallePedido dp JOIN Producto p ON dp.id_producto=p.id_Producto GROUP BY dp.id_producto ORDER BY tv DESC LIMIT 1")->fetch_assoc();
    $menosStock = $conn->query("SELECT nombre, stock FROM Producto ORDER BY stock ASC LIMIT 1")->fetch_assoc();
    $ventasRecientes = $conn->query("SELECT COUNT(*) as t FROM Pedido WHERE fecha_pedido>=DATE_SUB(NOW(),INTERVAL 7 DAY)")->fetch_assoc()['t'];
    $totalMes = $conn->query("SELECT SUM(total) as t FROM Pedido WHERE estado_pedido='Aprobado' AND MONTH(fecha_pedido)=MONTH(NOW()) AND YEAR(fecha_pedido)=YEAR(NOW())")->fetch_assoc()['t'];
    $top5 = $conn->query("SELECT p.nombre, SUM(dp.cantidad) AS tv, SUM(dp.subtotal) AS ing FROM DetallePedido dp JOIN Producto p ON dp.id_producto=p.id_Producto GROUP BY dp.id_producto ORDER BY tv DESC LIMIT 5");
    $ultimasVentas = $conn->query("SELECT pe.id_pedido, DATE_FORMAT(pe.fecha_pedido,'%d/%m/%Y %H:%i') AS fecha, pe.total, pe.estado_pedido, pe.cliente_tipo, COALESCE(pe.nombre_cliente, u.nombre,'Cliente eliminado') AS cliente FROM Pedido pe LEFT JOIN Usuario u ON pe.id_usuario=u.id_usuario ORDER BY pe.id_pedido DESC LIMIT 5");
}

// Categorías
$cats_all = [];
$rc = $conn->query("SELECT id_categoria, nombre FROM Categoria ORDER BY nombre ASC");
while ($cc = $rc->fetch_assoc()) $cats_all[] = $cc;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Panel de Control | TyT Products</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --blue:#0984e3; --dark:#2d3436; --sidebar:#1e272e; --bg:#f4f7f6; --red:#e74c3c; --green:#27ae60; --orange:#f39c12; }
        * { box-sizing:border-box; }
        body { font-family:'Segoe UI',sans-serif; margin:0; display:flex; background:var(--bg); min-height:100vh; }
        .sidebar { width:250px; background:var(--sidebar); height:100vh; position:fixed; color:white; padding:25px 20px; display:flex; flex-direction:column; overflow-y:auto; }
        .sidebar h2 { color:var(--blue); margin-bottom:30px; text-align:center; font-size:20px; }
        .sidebar a { display:block; color:#d2dae2; text-decoration:none; padding:11px 14px; border-radius:8px; margin-bottom:6px; transition:.3s; font-size:14px; }
        .sidebar a:hover, .sidebar a.active { background:var(--blue); color:white; }
        .sidebar a i { margin-right:8px; width:16px; }
        .sidebar .sep { border-top:1px solid rgba(255,255,255,.1); margin:12px 0; }
        .sidebar .admin-info { font-size:12px; color:#aaa; text-align:center; padding:8px 0; }
        .sidebar .spacer { flex:1; }
        .sidebar a.logout { color:#ff7675; }
        .sidebar a.logout:hover { background:var(--red); color:white; }
        .main { margin-left:250px; flex:1; padding:40px; }
        .stats-row { display:grid; grid-template-columns:repeat(4,1fr); gap:20px; margin-bottom:25px; }
        .card-stat { background:white; padding:22px; border-radius:15px; display:flex; align-items:center; box-shadow:0 4px 12px rgba(0,0,0,.05); }
        .card-stat i { font-size:24px; color:var(--blue); margin-right:18px; background:#f0f7ff; padding:16px; border-radius:12px; }
        .card-stat b { font-size:20px; display:block; }
        .card-stat span { font-size:12px; color:#888; }
        .glass-card { background:white; padding:30px; border-radius:15px; box-shadow:0 4px 20px rgba(0,0,0,.05); margin-bottom:25px; }
        table { width:100%; border-collapse:collapse; }
        th { text-align:left; padding:12px 15px; border-bottom:2px solid #f0f0f0; color:#555; font-size:11px; text-transform:uppercase; letter-spacing:.5px; }
        td { padding:12px 15px; border-bottom:1px solid #f9f9f9; font-size:14px; vertical-align:middle; }
        tbody tr:hover td { background:#fafcff; }
        .btn-primary   { background:var(--blue);  color:white; border:none; padding:8px 14px; border-radius:6px; cursor:pointer; text-decoration:none; font-size:13px; display:inline-block; font-family:inherit; }
        .btn-secondary { background:#f0f0f0; color:#333; border:none; padding:8px 14px; border-radius:6px; cursor:pointer; text-decoration:none; font-size:13px; display:inline-block; font-family:inherit; }
        .btn-danger    { background:var(--red); color:white; border:none; padding:8px 14px; border-radius:6px; cursor:pointer; font-size:13px; display:inline-block; font-family:inherit; }
        .btn-success   { background:var(--green); color:white; border:none; padding:8px 14px; border-radius:6px; cursor:pointer; text-decoration:none; font-size:13px; display:inline-block; font-family:inherit; }
        /* ── NUEVO: botón imprimir ── */
        .btn-print { background:#6c5ce7; color:white; border:none; padding:8px 14px; border-radius:6px; cursor:pointer; font-size:13px; display:inline-block; font-family:inherit; text-decoration:none; }
        .btn-print:hover { background:#5a4bd1; }
        .badge { padding:5px 11px; border-radius:20px; font-size:11px; font-weight:bold; color:white; }
        .pago-tag { padding:3px 9px; border-radius:12px; font-size:11px; font-weight:600; }
        .pago-transferencia { background:#e8f4fd; color:#1a6fa0; }
        .pago-entrega       { background:#fff8e1; color:#b58100; }
        .pago-otro          { background:#f0f0f0; color:#555; }
        .alert-info    { background:#e8f4fd; color:#1a6fa0; padding:14px 18px; border-radius:10px; margin-bottom:18px; border-left:4px solid var(--blue); }
        .alert-warning { background:#fff8e1; color:#b58100; padding:14px 18px; border-radius:10px; margin-bottom:18px; border-left:4px solid var(--orange); }
        .alert-danger  { background:#fdecea; color:#a93226; padding:14px 18px; border-radius:10px; margin-bottom:18px; border-left:4px solid var(--red); }
        .stock-lista { display:flex; flex-wrap:wrap; gap:8px; margin-top:10px; }
        .stock-tag { background:#fff3cd; color:#856404; border:1px solid #ffc107; padding:4px 12px; border-radius:20px; font-size:12px; font-weight:600; }
        .stock-tag.critico { background:#fdecea; color:#a93226; border-color:var(--red); }
        .paginacion { display:flex; gap:6px; margin-top:20px; justify-content:flex-end; align-items:center; flex-wrap:wrap; }
        .paginacion a, .paginacion span { padding:7px 13px; border-radius:6px; font-size:13px; text-decoration:none; border:1px solid #ddd; color:#333; }
        .paginacion a:hover { background:var(--blue); color:white; border-color:var(--blue); }
        .paginacion .activa { background:var(--blue); color:white; border-color:var(--blue); font-weight:bold; pointer-events:none; }
        .form-input { width:100%; padding:9px 12px; border:1px solid #ddd; border-radius:6px; font-size:14px; margin-top:4px; font-family:inherit; }
        .form-input:focus { outline:none; border-color:var(--blue); box-shadow:0 0 0 3px rgba(9,132,227,.1); }
        .form-group { margin-bottom:15px; }
        .form-group label { font-size:13px; font-weight:600; color:#555; }
        .modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.45); z-index:1000; align-items:center; justify-content:center; }
        .modal-overlay.show { display:flex; }
        .modal-box { background:white; border-radius:14px; padding:35px 40px; max-width:420px; width:90%; text-align:center; box-shadow:0 20px 60px rgba(0,0,0,.2); animation:popIn .2s ease; }
        @keyframes popIn { from{transform:scale(.85);opacity:0} to{transform:scale(1);opacity:1} }
        .modal-box .modal-icon { font-size:50px; color:var(--red); margin-bottom:15px; }
        .modal-box h3 { margin:0 0 10px; font-size:20px; }
        .modal-box p { color:#666; margin-bottom:25px; font-size:14px; }
        .modal-btns { display:flex; gap:12px; justify-content:center; }
        #preview-img { display:none; width:80px; height:80px; object-fit:cover; border-radius:8px; margin-top:10px; border:2px solid #ddd; }
        #preview-img.visible { display:block; }
        .nov-grid { display:grid; grid-template-columns:repeat(2,1fr); gap:20px; margin-bottom:25px; }
        .nov-card { background:var(--bg); border-radius:12px; padding:22px 25px; border-left:4px solid var(--blue); }
        .nov-card.verde { border-left-color:var(--green); }
        .nov-card.naranja { border-left-color:var(--orange); }
        .nov-card.rojo { border-left-color:var(--red); }
        .nov-card small { font-size:11px; text-transform:uppercase; letter-spacing:.5px; color:#888; font-weight:600; }
        .nov-card p { margin:6px 0 0; font-size:20px; font-weight:700; color:var(--dark); }
        .nov-card span { font-size:13px; color:#666; }
        .tabla-venta th { background:#f4f7f6; padding:10px 12px; font-size:12px; text-transform:uppercase; color:#666; border-bottom:2px solid #eee; }
        .tabla-venta td { padding:8px 10px; border-bottom:1px solid #f0f0f0; vertical-align:middle; }
        .total-box { background:var(--bg); border-radius:10px; padding:18px 22px; display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; }
        .total-box span { font-size:15px; color:#555; }
        .total-box b { font-size:24px; color:var(--blue); }
        .input-cant { width:80px; padding:7px 10px; border:1px solid #ddd; border-radius:6px; font-size:13px; text-align:center; font-family:inherit; }
        .radio-group { display:flex; border:1px solid #ddd; border-radius:6px; overflow:hidden; margin-top:6px; }
        .radio-group input[type="radio"] { display:none; }
        .radio-group label { flex:1; text-align:center; padding:9px 12px; font-size:13px; cursor:pointer; font-weight:500; color:#555; transition:.2s; border-right:1px solid #ddd; }
        .radio-group label:last-of-type { border-right:none; }
        .radio-group input[type="radio"]:checked + label { background:var(--blue); color:white; font-weight:600; }
        .radio-group label:hover { background:#f0f7ff; }
        .radio-group input[type="radio"]:checked + label:hover { background:var(--blue); }
        .ac-wrap { position:relative; }
        .ac-dropdown { display:none; position:absolute; top:100%; left:0; right:0; background:white; border:1px solid #ddd; border-top:none; border-radius:0 0 8px 8px; box-shadow:0 6px 18px rgba(0,0,0,.12); z-index:500; max-height:240px; overflow-y:auto; }
        .ac-item { padding:10px 14px; cursor:pointer; border-bottom:1px solid #f5f5f5; transition:.1s; }
        .ac-item:last-child { border-bottom:none; }
        .ac-item:hover { background:#f0f7ff; }
        .ac-nombre { font-weight:600; font-size:13px; color:var(--dark); }
        .ac-meta { font-size:11px; color:#888; margin-top:2px; }
        .ac-empty { padding:12px 14px; font-size:13px; color:#aaa; font-style:italic; }
        .ac-input { width:100%; padding:9px 12px; border:1px solid #ddd; border-radius:6px; font-size:14px; font-family:inherit; margin-top:4px; }
        .ac-input:focus { outline:none; border-color:var(--blue); box-shadow:0 0 0 3px rgba(9,132,227,.1); }
        .ac-selected { font-size:12px; color:var(--green); font-weight:600; margin-top:5px; display:none; }
        .seccion-cliente-manual { background:var(--bg); border-radius:10px; padding:18px; margin-top:10px; }

        /* ── NOTIFICACIÓN DE NUEVO PEDIDO ── */
        #notifNuevoPedido {
            display:none;
            position:fixed;
            top:20px; right:20px;
            background:var(--green);
            color:white;
            padding:14px 20px;
            border-radius:12px;
            box-shadow:0 6px 20px rgba(0,0,0,.2);
            z-index:9999;
            font-size:14px;
            font-weight:600;
            animation:slideInRight .4s ease;
            max-width:300px;
            cursor:pointer;
        }
        #notifNuevoPedido i { margin-right:8px; }
        @keyframes slideInRight {
            from { transform:translateX(120%); opacity:0; }
            to   { transform:translateX(0);    opacity:1; }
        }
        /* Badge pendientes en sidebar */
        .badge-sidebar {
            background:var(--red);
            color:white;
            font-size:10px;
            font-weight:700;
            padding:2px 7px;
            border-radius:10px;
            margin-left:6px;
            vertical-align:middle;
        }
    </style>
</head>
<body>

<!-- ── NOTIFICACIÓN FLOTANTE DE NUEVO PEDIDO ── -->
<div id="notifNuevoPedido" onclick="irAVentas()">
    <i class="fas fa-bell"></i>
    <span id="notifTexto">¡Nuevo pedido recibido!</span>
    <button onclick="cerrarNotif(event)" style="background:none;border:none;color:white;font-size:16px;cursor:pointer;margin-left:10px;float:right;">×</button>
</div>

<div class="modal-overlay" id="modalEliminar">
    <div class="modal-box">
        <div class="modal-icon"><i class="fas fa-exclamation-triangle"></i></div>
        <h3 id="modalTitulo">Confirmar eliminación</h3>
        <p id="modalMensaje">Esta acción no se puede deshacer.</p>
        <div class="modal-btns">
            <button class="btn-secondary" onclick="cerrarModal()"><i class="fas fa-times"></i> Cancelar</button>
            <a id="btnConfirmar" href="#" class="btn-danger"><i class="fas fa-trash"></i> Sí, eliminar</a>
        </div>
    </div>
</div>

<div class="sidebar">
    <h2><i class="fas fa-store"></i> TyT Panel</h2>
    <div class="admin-info"><i class="fas fa-user-shield"></i> <?= htmlspecialchars($_SESSION['admin_nombre']) ?></div>
    <div class="sep"></div>
    <a href="admin.php"                         class="<?= $accion=='listar'          ?'active':'' ?>"><i class="fas fa-boxes"></i> Inventario</a>
    <a href="admin.php?accion=crear"            class="<?= $accion=='crear'           ?'active':'' ?>"><i class="fas fa-plus-circle"></i> Nuevo Producto</a>
    <a href="admin.php?accion=crear_categoria"  class="<?= $accion=='crear_categoria' ?'active':'' ?>"><i class="fas fa-folder-plus"></i> Nueva Categoría</a>
    <div class="sep"></div>
    <a href="admin.php?accion=ventas" id="linkVentas" class="<?= ($accion=='ventas'||$accion=='ver_venta') ?'active':'' ?>">
        <i class="fas fa-receipt"></i> Ventas
        <?php if ($ventasPend > 0): ?>
            <span class="badge-sidebar" id="badgePendientes"><?= $ventasPend ?></span>
        <?php endif; ?>
    </a>
    <a href="admin.php?accion=registrar_venta"  class="<?= $accion=='registrar_venta' ?'active':'' ?>"><i class="fas fa-cash-register"></i> Registrar Venta</a>
    <div class="sep"></div>
    <a href="admin.php?accion=usuarios"         class="<?= ($accion=='usuarios'||$accion=='crear_usuario'||$accion=='editar_usuario') ?'active':'' ?>"><i class="fas fa-users"></i> Usuarios</a>
    <a href="admin.php?accion=crear_usuario"    class="<?= $accion=='crear_usuario'   ?'active':'' ?>"><i class="fas fa-user-plus"></i> Registrar Usuario</a>
    <div class="sep"></div>
    <a href="admin.php?accion=novedades"        class="<?= $accion=='novedades'       ?'active':'' ?>"><i class="fas fa-bell"></i> Novedades</a>
    <div class="spacer"></div>
    <div class="sep"></div>
    <a href="admin.php?accion=logout" class="logout"><i class="fas fa-sign-out-alt"></i> Cerrar sesión</a>
</div>

<div class="main">
    <div class="stats-row">
        <div class="card-stat"><i class="fas fa-box-open"></i><div><b><?= $totalProd ?></b><span>Productos</span></div></div>
        <div class="card-stat"><i class="fas fa-tags"></i><div><b><?= $totalCat ?></b><span>Categorías</span></div></div>
        <div class="card-stat"><i class="fas fa-clock"></i><div><b><?= $ventasPend ?></b><span>Pendientes</span></div></div>
        <div class="card-stat"><i class="fas fa-users"></i><div><b><?= $totalUsers ?></b><span>Usuarios</span></div></div>
    </div>

    <?php
    // ── ALERTA STOCK BAJO (umbral 15 unidades) ──
    $sbArr = [];
    while ($sb = $stockBajo->fetch_assoc()) $sbArr[] = $sb;
    if (count($sbArr) > 0):
    ?>
    <div class="alert-warning">
        <b><i class="fas fa-exclamation-circle"></i> Productos con stock bajo (menos de 15 unidades):</b>
        <div class="stock-lista">
            <?php foreach ($sbArr as $sb): ?>
                <span class="stock-tag <?= $sb['stock']==0 ? 'critico' : ($sb['stock']<5 ? 'critico' : '') ?>">
                    <?= htmlspecialchars($sb['nombre']) ?> &mdash;
                    <?= $sb['stock']==0 ? 'Sin stock' : $sb['stock'].' uds' ?>
                </span>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="glass-card">

    <?php /* ── INVENTARIO ── */
    if ($accion == "listar"):
        $buscar_admin  = trim($_GET['buscar']   ?? '');
        $cat_filtro    = intval($_GET['cat_id'] ?? 0);
        $por_pagina    = 10;
        $pagina_actual = max(1, intval($_GET['pagina'] ?? 1));
        $offset        = ($pagina_actual - 1) * $por_pagina;
        $where = "WHERE 1=1"; $tipos_c = ""; $params_c = [];
        if ($buscar_admin !== "") {
            $where .= " AND (Producto.nombre LIKE ? OR Categoria.nombre LIKE ?)";
            $tipos_c .= "ss"; $p_s = "%$buscar_admin%";
            $params_c[] = $p_s; $params_c[] = $p_s;
        }
        if ($cat_filtro > 0) {
            $where .= " AND Producto.id_categoria = ?";
            $tipos_c .= "i"; $params_c[] = $cat_filtro;
        }
        $base = "FROM Producto LEFT JOIN Categoria ON Producto.id_categoria=Categoria.id_categoria $where";
        $cnt = $conn->prepare("SELECT COUNT(*) as t $base");
        if ($tipos_c) $cnt->bind_param($tipos_c, ...$params_c);
        $cnt->execute(); $total_filas = $cnt->get_result()->fetch_assoc()['t']; $cnt->close();
        $total_pags = max(1, ceil($total_filas / $por_pagina));
        $params_pag = array_merge($params_c, [$por_pagina, $offset]);
        $stmt_list = $conn->prepare("SELECT Producto.*, Categoria.nombre as cat_nombre $base ORDER BY Producto.id_Producto DESC LIMIT ? OFFSET ?");
        $stmt_list->bind_param($tipos_c."ii", ...$params_pag);
        $stmt_list->execute(); $res = $stmt_list->get_result();
    ?>
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; flex-wrap:wrap; gap:10px;">
            <h3 style="margin:0;">Inventario <small style="font-size:13px;color:#aaa;font-weight:400;"><?= $total_filas ?> productos</small></h3>
            <form method="GET" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                <input type="hidden" name="accion" value="listar">
                <select name="cat_id" class="form-input" style="width:160px;margin-top:0;" onchange="this.form.submit()">
                    <option value="0">Todas las categorías</option>
                    <?php foreach ($cats_all as $ca): ?>
                        <option value="<?= $ca['id_categoria'] ?>" <?= $cat_filtro==$ca['id_categoria']?'selected':'' ?>><?= htmlspecialchars($ca['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" name="buscar" placeholder="Buscar..." value="<?= htmlspecialchars($buscar_admin) ?>" class="form-input" style="width:200px;margin-top:0;">
                <button type="submit" class="btn-primary"><i class="fas fa-search"></i></button>
                <?php if ($buscar_admin||$cat_filtro): ?><a href="admin.php" class="btn-secondary">Limpiar</a><?php endif; ?>
            </form>
        </div>
        <table>
            <thead><tr><th>Imagen</th><th>Nombre</th><th>Categoría</th><th>Precio</th><th>Stock</th><th>Acciones</th></tr></thead>
            <tbody>
                <?php while ($row = $res->fetch_assoc()): ?>
                <tr>
                    <td><img src="imagenes/<?= htmlspecialchars($row['imagen']) ?>" width="45" height="45" style="object-fit:cover;border-radius:6px;border:1px solid #eee;" onerror="this.src='imagenes/default.jpg'"></td>
                    <td><b><?= htmlspecialchars($row['nombre']) ?></b></td>
                    <td><?= htmlspecialchars($row['cat_nombre'] ?? 'Sin categoría') ?></td>
                    <td>$<?= number_format($row['precio'],2) ?></td>
                    <td>
                        <?php if ($row['stock']==0): ?><span class="badge" style="background:var(--red);">Sin stock</span>
                        <?php elseif ($row['stock']<5): ?><span class="badge" style="background:var(--red);"><?= $row['stock'] ?> uds</span>
                        <?php elseif ($row['stock']<15): ?><span class="badge" style="background:var(--orange);"><?= $row['stock'] ?> uds</span>
                        <?php else: ?><?= $row['stock'] ?>
                        <?php endif; ?>
                    </td>
                    <td>
                        <a href="admin.php?accion=editar&id=<?= $row['id_Producto'] ?>" class="btn-secondary" style="padding:6px 10px;"><i class="fas fa-edit"></i></a>
                        <button class="btn-danger" style="padding:6px 10px;margin-left:5px;" onclick="abrirModal('admin.php?accion=eliminar&id=<?= $row['id_Producto'] ?>','Eliminar producto','El producto será eliminado permanentemente.')"><i class="fas fa-trash"></i></button>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
        <?php if ($total_pags > 1): ?>
        <div class="paginacion">
            <?php if ($pagina_actual>1): ?><a href="?accion=listar&buscar=<?= urlencode($buscar_admin) ?>&cat_id=<?= $cat_filtro ?>&pagina=<?= $pagina_actual-1 ?>"><i class="fas fa-chevron-left"></i></a><?php endif; ?>
            <?php for ($i=1;$i<=$total_pags;$i++): ?>
                <?php if ($i==1||$i==$total_pags||abs($i-$pagina_actual)<=2): ?>
                    <a href="?accion=listar&buscar=<?= urlencode($buscar_admin) ?>&cat_id=<?= $cat_filtro ?>&pagina=<?= $i ?>" class="<?= $i==$pagina_actual?'activa':'' ?>"><?= $i ?></a>
                <?php elseif (abs($i-$pagina_actual)==3): ?><span>...</span><?php endif; ?>
            <?php endfor; ?>
            <?php if ($pagina_actual<$total_pags): ?><a href="?accion=listar&buscar=<?= urlencode($buscar_admin) ?>&cat_id=<?= $cat_filtro ?>&pagina=<?= $pagina_actual+1 ?>"><i class="fas fa-chevron-right"></i></a><?php endif; ?>
        </div>
        <?php endif; ?>

    <?php /* ── LISTA DE VENTAS ── */
    elseif ($accion == "ventas"):
        $bc = trim($_GET['buscar_cliente'] ?? '');
        $bf = trim($_GET['buscar_fecha']   ?? '');
        $sql_v = "SELECT pe.id_pedido, pe.total, pe.estado_pedido, pe.tipo_venta, pe.cliente_tipo,
                         pe.direccionEnvio,
                         DATE_FORMAT(pe.fecha_pedido,'%d/%m/%Y %H:%i') AS fecha_fmt,
                         COALESCE(pe.nombre_cliente, u.nombre, 'Cliente eliminado') AS cliente,
                         COALESCE(pa.metodo_pago,'No especificado') AS metodo_pago
                  FROM Pedido pe
                  LEFT JOIN Usuario u  ON pe.id_usuario = u.id_usuario
                  LEFT JOIN Pago pa    ON pe.id_pedido  = pa.id_pedido
                  WHERE 1=1";
        $tp = ""; $pp = [];
        if ($bc) { $sql_v .= " AND COALESCE(pe.nombre_cliente,u.nombre,'') LIKE ?"; $tp .= "s"; $pp[] = "%$bc%"; }
        if ($bf) { $sql_v .= " AND DATE(pe.fecha_pedido) = ?"; $tp .= "s"; $pp[] = $bf; }
        $sql_v .= " ORDER BY pe.id_pedido DESC";
        $sv = $conn->prepare($sql_v);
        if ($tp) $sv->bind_param($tp, ...$pp);
        $sv->execute(); $ventas = $sv->get_result();
    ?>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px;flex-wrap:wrap;gap:10px;">
            <h3 style="margin:0;">Gestión de Ventas</h3>
            <a href="admin.php?accion=registrar_venta" class="btn-success"><i class="fas fa-cash-register"></i> Registrar Venta</a>
        </div>
        <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:20px;padding:15px;background:var(--bg);border-radius:10px;">
            <input type="hidden" name="accion" value="ventas">
            <input type="text" name="buscar_cliente" placeholder="Buscar cliente..." value="<?= htmlspecialchars($bc) ?>" class="form-input" style="width:200px;margin-top:0;">
            <input type="date" name="buscar_fecha" value="<?= htmlspecialchars($bf) ?>" class="form-input" style="width:160px;margin-top:0;">
            <button type="submit" class="btn-primary"><i class="fas fa-search"></i> Buscar</button>
            <?php if ($bc||$bf): ?><a href="admin.php?accion=ventas" class="btn-secondary">Limpiar</a><?php endif; ?>
        </form>
        <?php if ($ventas->num_rows===0): ?>
            <div class="alert-info"><i class="fas fa-info-circle"></i> No se encontraron ventas.</div>
        <?php else: ?>
        <table>
            <thead><tr><th>ID</th><th>Cliente</th><th>Fecha</th><th>Total</th><th>Tipo</th><th>Pago</th><th>Estado</th><th>Acciones</th></tr></thead>
            <tbody>
                <?php while ($row = $ventas->fetch_assoc()):
                    if ($row['estado_pedido']=='Aprobado')      $col='var(--green)';
                    elseif ($row['estado_pedido']=='Pendiente') $col='var(--orange)';
                    else                                        $col='var(--red)';
                    $met = strtolower($row['metodo_pago']);
                    if (strpos($met,'transfer')!==false)    $pc='pago-transferencia';
                    elseif (strpos($met,'entrega')!==false) $pc='pago-entrega';
                    else                                    $pc='pago-otro';
                ?>
                <tr>
                    <td><b>#<?= $row['id_pedido'] ?></b></td>
                    <td>
                        <?= htmlspecialchars($row['cliente']) ?>
                        <?php if ($row['cliente_tipo']==='manual'): ?>
                            <span style="font-size:10px;background:#f0f0f0;padding:1px 6px;border-radius:8px;color:#888;margin-left:4px;">manual</span>
                        <?php endif; ?>
                    </td>
                    <td><?= $row['fecha_fmt'] ?></td>
                    <td><b>$<?= number_format($row['total'],2) ?></b></td>
                    <td><span style="font-size:11px;"><?= $row['tipo_venta']==='local'?'🏪 Local':'🛵 Domicilio' ?></span></td>
                    <td><span class="pago-tag <?= $pc ?>"><?= htmlspecialchars($row['metodo_pago']) ?></span></td>
                    <td><span class="badge" style="background:<?= $col ?>;"><?= htmlspecialchars($row['estado_pedido']) ?></span></td>
                    <td style="white-space:nowrap;">
                        <form method="POST" style="display:inline-flex;gap:5px;align-items:center;">
                            <input type="hidden" name="id_pedido" value="<?= $row['id_pedido'] ?>">
                            <select name="estado" class="form-input" style="width:auto;padding:5px 8px;margin:0;">
                                <option <?= $row['estado_pedido']=='Pendiente'?'selected':'' ?>>Pendiente</option>
                                <option <?= $row['estado_pedido']=='Aprobado' ?'selected':'' ?>>Aprobado</option>
                                <option <?= $row['estado_pedido']=='Cancelado'?'selected':'' ?>>Cancelado</option>
                            </select>
                            <button name="actualizar_pago" class="btn-primary" style="padding:5px 10px;">OK</button>
                        </form>
                        <a href="admin.php?accion=ver_venta&id=<?= $row['id_pedido'] ?>" class="btn-secondary" style="margin-left:5px;padding:6px 10px;"><i class="fas fa-eye"></i></a>
                        <!-- ── BOTÓN IMPRIMIR RECIBO ── -->
                        <a href="admin.php?accion=imprimir_recibo&id=<?= $row['id_pedido'] ?>"
                           target="_blank"
                           class="btn-print"
                           style="margin-left:5px;padding:6px 10px;"
                           title="Imprimir recibo">
                           <i class="fas fa-print"></i>
                        </a>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
        <?php endif; ?>

    <?php /* ── VER DETALLE DE VENTA ── */
    elseif ($accion == "ver_venta" && isset($_GET['id'])):
        $id_venta = intval($_GET['id']);
        $stmt = $conn->prepare("SELECT dp.cantidad,dp.precioUnitario,dp.subtotal,p.nombre,p.imagen FROM DetallePedido dp INNER JOIN Producto p ON dp.id_producto=p.id_Producto WHERE dp.id_pedido=?");
        $stmt->bind_param("i",$id_venta); $stmt->execute(); $detalles=$stmt->get_result();
        $stmt2 = $conn->prepare("SELECT DATE_FORMAT(pe.fecha_pedido,'%d/%m/%Y %H:%i') AS fecha, pe.total, pe.estado_pedido, pe.tipo_venta, pe.direccionEnvio, pe.cliente_tipo, pe.nombre_cliente, pe.dui_cliente, pe.telefono_cliente, pe.correo_cliente, pe.direccion_cliente, COALESCE(u.nombre,'') AS u_nombre, COALESCE(u.dui,'') AS u_dui, COALESCE(u.telefono,'') AS u_tel, COALESCE(pa.metodo_pago,'No especificado') AS metodo_pago FROM Pedido pe LEFT JOIN Usuario u ON pe.id_usuario=u.id_usuario LEFT JOIN Pago pa ON pe.id_pedido=pa.id_pedido WHERE pe.id_pedido=?");
        $stmt2->bind_param("i",$id_venta); $stmt2->execute(); $cab=$stmt2->get_result()->fetch_assoc();
        $cli_nombre = ($cab['cliente_tipo']==='manual') ? $cab['nombre_cliente'] : $cab['u_nombre'];
        $cli_dui    = ($cab['cliente_tipo']==='manual') ? $cab['dui_cliente']    : $cab['u_dui'];
        $cli_tel    = ($cab['cliente_tipo']==='manual') ? $cab['telefono_cliente']: $cab['u_tel'];
    ?>
        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:20px;flex-wrap:wrap;gap:10px;">
            <div>
                <h3 style="margin:0 0 6px;">Venta #<?= $id_venta ?></h3>
                <small style="color:#888;line-height:2.2;">
                    <i class="fas fa-user"></i> <?= htmlspecialchars($cli_nombre) ?>
                    <?php if ($cli_dui): ?>&mdash; DUI: <b><?= htmlspecialchars($cli_dui) ?></b><?php endif; ?>
                    <?php if ($cli_tel):  ?>&mdash; Tel: <?= htmlspecialchars($cli_tel) ?><?php endif; ?>
                    &mdash; <i class="fas fa-calendar"></i> <?= $cab['fecha'] ?>
                    &mdash; Estado: <b><?= htmlspecialchars($cab['estado_pedido']) ?></b>
                    &mdash; Pago: <b><?= htmlspecialchars($cab['metodo_pago']) ?></b>
                    &mdash; <?= $cab['tipo_venta']==='local'?'🏪 Venta en local':'🛵 Envío a domicilio' ?>
                </small>
                <?php if ($cab['tipo_venta']==='domicilio' && !empty($cab['direccionEnvio'])): ?>
                    <br><small style="color:#888;"><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($cab['direccionEnvio']) ?></small>
                <?php endif; ?>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <!-- ── BOTÓN IMPRIMIR RECIBO (detalle) ── -->
                <a href="admin.php?accion=imprimir_recibo&id=<?= $id_venta ?>"
                   target="_blank"
                   class="btn-print">
                   <i class="fas fa-print"></i> Imprimir Recibo
                </a>
                <a href="admin.php?accion=ventas" class="btn-secondary"><i class="fas fa-arrow-left"></i> Volver</a>
            </div>
        </div>
        <?php if ($detalles->num_rows===0): ?>
            <div class="alert-info">Sin productos registrados.</div>
        <?php else: ?>
        <table>
            <thead><tr><th>Imagen</th><th>Producto</th><th>Cant.</th><th>P. Unitario</th><th>Subtotal</th></tr></thead>
            <tbody>
                <?php while ($d=$detalles->fetch_assoc()): ?>
                <tr>
                    <td><img src="imagenes/<?= htmlspecialchars($d['imagen']) ?>" width="45" height="45" style="object-fit:cover;border-radius:6px;border:1px solid #eee;" onerror="this.src='imagenes/default.jpg'"></td>
                    <td><?= htmlspecialchars($d['nombre']) ?></td>
                    <td><?= $d['cantidad'] ?></td>
                    <td>$<?= number_format($d['precioUnitario'],2) ?></td>
                    <td>$<?= number_format($d['subtotal'],2) ?></td>
                </tr>
                <?php endwhile; ?>
            </tbody>
            <tfoot>
                <tr style="background:#f9f9f9;"><td colspan="4" style="text-align:right;font-weight:bold;padding:15px;">Total:</td><td style="font-weight:bold;padding:15px;color:var(--blue);">$<?= number_format($cab['total'],2) ?></td></tr>
            </tfoot>
        </table>
        <?php endif; ?>

    <?php /* ── REGISTRAR VENTA ── */
    elseif ($accion == "registrar_venta"):
        $sinStock = $conn->query("SELECT COUNT(*) as t FROM Producto WHERE stock > 0")->fetch_assoc()['t'];
    ?>
        <h3 style="margin:0 0 22px;"><i class="fas fa-cash-register" style="color:var(--blue);"></i> Registrar Nueva Venta</h3>

        <?php if ($err_venta !== ''): ?>
            <div class="alert-danger"><i class="fas fa-times-circle"></i> <?= htmlspecialchars($err_venta) ?></div>
        <?php endif; ?>

        <?php if ($sinStock == 0): ?>
            <div class="alert-warning">No hay productos con stock disponible.</div>
        <?php else: ?>

        <form method="POST" id="formVenta">
            <input type="hidden" name="guardar_venta_admin" value="1">

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:15px;margin-bottom:5px;">
                <div class="form-group" style="margin:0;">
                    <label>Tipo de venta</label>
                    <div class="radio-group">
                        <input type="radio" name="tipo_venta" id="tv_domicilio" value="domicilio" checked>
                        <label for="tv_domicilio"><i class="fas fa-motorcycle"></i> Envío a domicilio</label>
                        <input type="radio" name="tipo_venta" id="tv_local" value="local">
                        <label for="tv_local"><i class="fas fa-store"></i> Venta en local</label>
                    </div>
                </div>
                <div class="form-group" style="margin:0;">
                    <label>Método de pago *</label>
                    <select name="metodo_p" id="selectMetodo" class="form-input" required>
                        <option value="Transferencia">Transferencia</option>
                        <option value="Contra entrega" id="opcionContraentrega">Contra entrega</option>
                        <option value="Efectivo">Efectivo</option>
                    </select>
                </div>
            </div>

            <div class="form-group" id="seccionDireccion">
                <label>Dirección de envío *</label>
                <input type="text" name="direccion_v" class="form-input" placeholder="Ej: Colonia Las Flores, Calle 5, Casa 12" required>
            </div>

            <div class="form-group">
                <label>Tipo de cliente</label>
                <div class="radio-group" style="max-width:380px;">
                    <input type="radio" name="cliente_tipo" id="ct_reg" value="registrado" checked>
                    <label for="ct_reg"><i class="fas fa-user"></i> Cliente registrado</label>
                    <input type="radio" name="cliente_tipo" id="ct_man" value="manual">
                    <label for="ct_man"><i class="fas fa-user-edit"></i> Cliente manual</label>
                </div>
            </div>

            <div id="seccionClienteReg">
                <div class="form-group">
                    <label>Buscar cliente por nombre *</label>
                    <div class="ac-wrap">
                        <input type="text" class="ac-input" id="ac_usuario_input"
                               placeholder="Escribe el nombre del cliente..."
                               autocomplete="off" oninput="buscarUsuario(this)">
                        <input type="hidden" name="id_usuario_v" id="id_usuario_v" value="">
                        <div class="ac-dropdown" id="ac_usuario_drop"></div>
                    </div>
                    <div class="ac-selected" id="ac_usuario_sel"></div>
                </div>
            </div>

            <div id="seccionClienteMan" style="display:none;">
                <div class="seccion-cliente-manual">
                    <b style="font-size:13px;color:#555;display:block;margin-bottom:12px;"><i class="fas fa-user-edit"></i> Datos del cliente</b>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                        <div class="form-group" style="margin:0;">
                            <label>Nombre completo *</label>
                            <input type="text" name="cli_nombre" class="form-input" placeholder="Juan Pérez García">
                        </div>
                        <div class="form-group" style="margin:0;">
                            <label>DUI</label>
                            <input type="text" name="cli_dui" class="form-input" placeholder="01234567-8" maxlength="20">
                        </div>
                        <div class="form-group" style="margin:0;">
                            <label>Teléfono</label>
                            <input type="tel" name="cli_telefono" class="form-input" placeholder="7777-7777">
                        </div>
                        <div class="form-group" style="margin:0;">
                            <label>Correo</label>
                            <input type="email" name="cli_correo" class="form-input" placeholder="cliente@correo.com">
                        </div>
                    </div>
                    <div class="form-group" style="margin-top:12px;margin-bottom:0;">
                        <label>Dirección del cliente</label>
                        <input type="text" name="cli_direccion" class="form-input" placeholder="Dirección del cliente">
                    </div>
                </div>
            </div>

            <h4 style="margin:22px 0 12px;color:#444;font-size:14px;"><i class="fas fa-box" style="color:var(--blue);"></i> Productos de la venta</h4>
            <table class="tabla-venta" id="tablaVenta" style="width:100%;border-collapse:collapse;margin-bottom:15px;">
                <thead>
                    <tr>
                        <th style="width:38%;">Buscar producto</th>
                        <th style="width:14%;">Precio</th>
                        <th style="width:13%;">Stock</th>
                        <th style="width:13%;">Cantidad</th>
                        <th style="width:14%;">Subtotal</th>
                        <th style="width:8%;"></th>
                    </tr>
                </thead>
                <tbody id="filasVenta"></tbody>
            </table>
            <button type="button" class="btn-secondary" onclick="agregarFila()" style="margin-bottom:22px;"><i class="fas fa-plus"></i> Agregar producto</button>

            <div class="total-box">
                <span>Total de la venta:</span>
                <b id="totalDisplay">$0.00</b>
            </div>

            <div style="display:flex;gap:10px;">
                <button type="submit" class="btn-primary" id="btnRegistrar" disabled>
                    <i class="fas fa-check-circle"></i> Registrar Venta
                </button>
                <a href="admin.php?accion=ventas" class="btn-secondary">Cancelar</a>
            </div>
        </form>
        <?php endif; ?>

    <?php /* ── CREAR/EDITAR PRODUCTO ── */
    elseif ($accion == "crear" || $accion == "editar"):
        $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
        $p  = ($id>0) ? $conn->query("SELECT * FROM Producto WHERE id_Producto=$id")->fetch_assoc() : null;
        if ($id>0 && $p===null) { header("Location: admin.php"); exit; }
    ?>
        <h3><?= $id>0?'Editar':'Nuevo' ?> Producto</h3>
        <?php if ($err_img):  ?><div class="alert-danger"><i class="fas fa-times-circle"></i> <?= htmlspecialchars($err_img)  ?></div><?php endif; ?>
        <?php if ($err_prod): ?><div class="alert-danger"><i class="fas fa-times-circle"></i> <?= htmlspecialchars($err_prod) ?></div><?php endif; ?>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="id_producto"   value="<?= $id ?>">
            <input type="hidden" name="imagen_actual" value="<?= htmlspecialchars($p['imagen']??'default.jpg') ?>">
            <div class="form-group"><label>Nombre *</label><input name="nombre" class="form-input" value="<?= htmlspecialchars($p['nombre']??'') ?>" required></div>
            <div class="form-group"><label>Descripción</label><textarea name="descripcion" class="form-input" style="height:80px;resize:vertical;"><?= htmlspecialchars($p['descripcion']??'') ?></textarea></div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:15px;">
                <div class="form-group"><label>Precio * ($)</label><input type="number" step="0.01" min="0.01" name="precio" class="form-input" value="<?= $p['precio']??'' ?>" required></div>
                <div class="form-group"><label>Stock *</label><input type="number" min="0" name="stock" class="form-input" value="<?= $p['stock']??0 ?>" required></div>
            </div>
            <div class="form-group"><label>Categoría</label>
                <select name="categoria" class="form-input">
                    <?php foreach ($cats_all as $ca): ?>
                        <option value="<?= $ca['id_categoria'] ?>" <?= ($p['id_categoria']??0)==$ca['id_categoria']?'selected':'' ?>><?= htmlspecialchars($ca['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Imagen <small style="color:#aaa;font-weight:400;">(JPG, PNG, WEBP o GIF)</small></label>
                <img id="preview-img" src="<?= !empty($p['imagen'])?'imagenes/'.htmlspecialchars($p['imagen']):'' ?>" class="<?= !empty($p['imagen'])?'visible':'' ?>" onerror="this.style.display='none'"><br>
                <input type="file" name="imagen" accept="image/jpeg,image/png,image/webp,image/gif" style="margin-top:8px;" onchange="previewImagen(this)">
                <small style="color:#aaa;display:block;margin-top:4px;"><?= $id>0?'Deja vacío para conservar la imagen actual.':'Sube una imagen del producto.' ?></small>
            </div>
            <div style="display:flex;gap:10px;margin-top:8px;">
                <button type="submit" name="guardar_producto" class="btn-primary"><i class="fas fa-save"></i> Guardar</button>
                <a href="admin.php" class="btn-secondary">Cancelar</a>
            </div>
        </form>

    <?php elseif ($accion == "crear_categoria"): ?>
        <h3>Nueva Categoría</h3>
        <form method="POST">
            <div class="form-group"><label>Nombre *</label><input name="nombre_cat" class="form-input" required></div>
            <div class="form-group"><label>Descripción</label><textarea name="descripcion_cat" class="form-input" style="height:80px;resize:vertical;"></textarea></div>
            <div style="display:flex;gap:10px;"><button type="submit" name="guardar_categoria" class="btn-primary"><i class="fas fa-save"></i> Guardar</button><a href="admin.php" class="btn-secondary">Volver</a></div>
        </form>

    <?php /* ── USUARIOS ── */
    elseif ($accion == "usuarios"):
        $bu = trim($_GET['buscar_u'] ?? '');
        if ($bu) {
            $stu = $conn->prepare("SELECT * FROM Usuario WHERE nombre LIKE ? OR correo LIKE ? ORDER BY id_usuario DESC");
            $pu = "%$bu%"; $stu->bind_param("ss",$pu,$pu);
        } else {
            $stu = $conn->prepare("SELECT * FROM Usuario ORDER BY id_usuario DESC");
        }
        $stu->execute(); $lista_users = $stu->get_result();
    ?>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:10px;">
            <h3 style="margin:0;">Gestión de Usuarios</h3>
            <a href="admin.php?accion=crear_usuario" class="btn-success"><i class="fas fa-user-plus"></i> Registrar Usuario</a>
        </div>
        <form method="GET" style="display:flex;gap:8px;margin-bottom:20px;">
            <input type="hidden" name="accion" value="usuarios">
            <input type="text" name="buscar_u" placeholder="Buscar por nombre o correo..." value="<?= htmlspecialchars($bu) ?>" class="form-input" style="max-width:300px;margin-top:0;">
            <button type="submit" class="btn-primary"><i class="fas fa-search"></i></button>
            <?php if ($bu): ?><a href="admin.php?accion=usuarios" class="btn-secondary">Limpiar</a><?php endif; ?>
        </form>
        <?php if ($lista_users->num_rows===0): ?>
            <div class="alert-info">No se encontraron usuarios.</div>
        <?php else: ?>
        <table>
            <thead><tr><th>ID</th><th>Nombre</th><th>DUI</th><th>Correo</th><th>Teléfono</th><th>Acciones</th></tr></thead>
            <tbody>
                <?php while ($usr=$lista_users->fetch_assoc()): ?>
                <tr>
                    <td>#<?= $usr['id_usuario'] ?></td>
                    <td><b><?= htmlspecialchars($usr['nombre']) ?></b></td>
                    <td><?= htmlspecialchars($usr['dui'] ?? '—') ?></td>
                    <td><?= htmlspecialchars($usr['correo']) ?></td>
                    <td><?= htmlspecialchars($usr['telefono'] ?? '—') ?></td>
                    <td>
                        <a href="admin.php?accion=editar_usuario&id=<?= $usr['id_usuario'] ?>" class="btn-secondary" style="padding:6px 10px;"><i class="fas fa-edit"></i></a>
                        <button class="btn-danger" style="padding:6px 10px;margin-left:5px;" onclick="abrirModal('admin.php?accion=eliminar_usuario&id=<?= $usr['id_usuario'] ?>','Eliminar usuario','El usuario y sus datos serán eliminados.')"><i class="fas fa-trash"></i></button>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
        <?php endif; ?>

    <?php elseif ($accion=="crear_usuario"||$accion=="editar_usuario"):
        $id_u = intval($_GET['id'] ?? 0);
        $u    = ($id_u>0)?$conn->query("SELECT * FROM Usuario WHERE id_usuario=$id_u")->fetch_assoc():null;
        if ($id_u>0&&$u===null){header("Location: admin.php?accion=usuarios");exit;}
    ?>
        <h3><?= $id_u>0?'Editar':'Registrar' ?> Usuario</h3>
        <?php if ($err_user): ?><div class="alert-danger"><i class="fas fa-times-circle"></i> <?= htmlspecialchars($err_user) ?></div><?php endif; ?>
        <form method="POST">
            <input type="hidden" name="id_usuario" value="<?= $id_u ?>">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:15px;">
                <div class="form-group"><label>Nombre *</label><input name="nombre_u" class="form-input" value="<?= htmlspecialchars($u['nombre']??'') ?>" required></div>
                <div class="form-group"><label>Correo *</label><input type="email" name="correo_u" class="form-input" value="<?= htmlspecialchars($u['correo']??'') ?>" required></div>
                <div class="form-group">
                    <label>DUI</label>
                    <input type="text" name="dui_u" class="form-input" value="<?= htmlspecialchars($u['dui']??'') ?>" placeholder="01234567-8" maxlength="20">
                </div>
                <div class="form-group">
                    <label>Contraseña <?= $id_u>0?'<small style="color:#aaa;font-weight:400;">(deja vacío para no cambiarla)</small>':'*' ?></label>
                    <input type="password" name="password_u" class="form-input" placeholder="••••••••" <?= $id_u==0?'required':'' ?> autocomplete="new-password">
                </div>
                <div class="form-group"><label>Teléfono</label><input type="tel" name="telefono_u" class="form-input" value="<?= htmlspecialchars($u['telefono']??'') ?>"></div>
            </div>
            <div class="form-group"><label>Dirección</label><input name="direccion_u" class="form-input" value="<?= htmlspecialchars($u['direccion']??'') ?>"></div>
            <div style="display:flex;gap:10px;margin-top:8px;">
                <button type="submit" name="guardar_usuario" class="btn-primary"><i class="fas fa-save"></i> Guardar</button>
                <a href="admin.php?accion=usuarios" class="btn-secondary">Cancelar</a>
            </div>
        </form>

    <?php /* ── NOVEDADES ── */
    elseif ($accion == "novedades"): ?>
        <h3 style="margin:0 0 25px;"><i class="fas fa-bell" style="color:var(--blue);"></i> Novedades del negocio</h3>
        <div class="nov-grid">
            <div class="nov-card verde"><small><i class="fas fa-trophy"></i> Más vendido</small><p><?= $masVendido?htmlspecialchars($masVendido['nombre']):'Sin datos' ?></p><span><?= $masVendido?$masVendido['tv'].' uds':'' ?></span></div>
            <div class="nov-card rojo"><small><i class="fas fa-battery-quarter"></i> Menor stock</small><p><?= $menosStock?htmlspecialchars($menosStock['nombre']):'Sin datos' ?></p><span><?= $menosStock?$menosStock['stock'].' restantes':'' ?></span></div>
            <div class="nov-card naranja"><small><i class="fas fa-calendar-week"></i> Ventas últimos 7 días</small><p><?= $ventasRecientes ?></p><span>ventas</span></div>
            <div class="nov-card"><small><i class="fas fa-dollar-sign"></i> Recaudado este mes</small><p>$<?= number_format($totalMes??0,2) ?></p><span>ventas Aprobadas</span></div>
        </div>
        <h4 style="margin:0 0 15px;color:#444;"><i class="fas fa-chart-bar" style="color:var(--blue);"></i> Top 5 más vendidos</h4>
        <?php if ($top5&&$top5->num_rows>0): ?>
        <table style="margin-bottom:25px;">
            <thead><tr><th>#</th><th>Producto</th><th>Unidades</th><th>Ingresos</th></tr></thead>
            <tbody><?php $pos=1;while($t=$top5->fetch_assoc()): ?><tr><td><b><?= $pos++ ?></b></td><td><?= htmlspecialchars($t['nombre']) ?></td><td><?= $t['tv'] ?> uds</td><td>$<?= number_format($t['ing'],2) ?></td></tr><?php endwhile; ?></tbody>
        </table>
        <?php else: ?><div class="alert-info" style="margin-bottom:20px;">Sin ventas aún.</div><?php endif; ?>
        <h4 style="margin:0 0 15px;color:#444;"><i class="fas fa-receipt" style="color:var(--blue);"></i> Últimas 5 ventas</h4>
        <?php if ($ultimasVentas&&$ultimasVentas->num_rows>0): ?>
        <table>
            <thead><tr><th>ID</th><th>Cliente</th><th>Fecha</th><th>Total</th><th>Estado</th><th>Recibo</th></tr></thead>
            <tbody>
                <?php while($up=$ultimasVentas->fetch_assoc()):
                    if ($up['estado_pedido']=='Aprobado') $uc='var(--green)';
                    elseif ($up['estado_pedido']=='Pendiente') $uc='var(--orange)';
                    else $uc='var(--red)';
                ?>
                <tr>
                    <td><b>#<?= $up['id_pedido'] ?></b></td>
                    <td><?= htmlspecialchars($up['cliente']) ?></td>
                    <td><?= $up['fecha'] ?></td>
                    <td>$<?= number_format($up['total'],2) ?></td>
                    <td><span class="badge" style="background:<?= $uc ?>;"><?= htmlspecialchars($up['estado_pedido']) ?></span></td>
                    <td>
                        <a href="admin.php?accion=imprimir_recibo&id=<?= $up['id_pedido'] ?>" target="_blank" class="btn-print" style="padding:5px 10px;font-size:12px;">
                            <i class="fas fa-print"></i>
                        </a>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
        <?php else: ?><div class="alert-info">Sin ventas recientes.</div><?php endif; ?>

    <?php endif; ?>
    </div><!-- /.glass-card -->
</div><!-- /.main -->

<script>
// Modal eliminar
function abrirModal(url,titulo,mensaje){
    document.getElementById('btnConfirmar').href=url;
    document.getElementById('modalTitulo').textContent=titulo||'Confirmar';
    document.getElementById('modalMensaje').textContent=mensaje||'Esta acción no se puede deshacer.';
    document.getElementById('modalEliminar').classList.add('show');
}
function cerrarModal(){document.getElementById('modalEliminar').classList.remove('show');}
document.getElementById('modalEliminar').addEventListener('click',function(e){if(e.target===this)cerrarModal();});

// Preview imagen
function previewImagen(input){
    var img=document.getElementById('preview-img');
    if(input.files&&input.files[0]){
        var r=new FileReader();
        r.onload=function(e){img.src=e.target.result;img.style.display='block';img.classList.add('visible');};
        r.readAsDataURL(input.files[0]);
    }
}

// ── TIPO DE VENTA ──
function toggleTipoVenta(){
    var tipo=document.querySelector('input[name="tipo_venta"]:checked');
    if(!tipo)return;
    var esLocal=(tipo.value==='local');
    var secDir=document.getElementById('seccionDireccion');
    var inputDir=secDir?secDir.querySelector('input[name="direccion_v"]'):null;
    if(secDir) secDir.style.display=esLocal?'none':'block';
    if(inputDir) inputDir.required=!esLocal;
    var opCE=document.getElementById('opcionContraentrega');
    var sel=document.getElementById('selectMetodo');
    if(opCE){
        opCE.disabled=esLocal;
        opCE.style.display=esLocal?'none':'';
        if(esLocal&&sel.value==='Contra entrega') sel.value='Efectivo';
    }
}
document.querySelectorAll('input[name="tipo_venta"]').forEach(function(r){r.addEventListener('change',toggleTipoVenta);});

// ── TIPO DE CLIENTE ──
function toggleClienteTipo(){
    var tipo=document.querySelector('input[name="cliente_tipo"]:checked');
    if(!tipo)return;
    var secReg=document.getElementById('seccionClienteReg');
    var secMan=document.getElementById('seccionClienteMan');
    var inpId=document.getElementById('id_usuario_v');
    var inpNom=document.querySelector('input[name="cli_nombre"]');
    if(secReg) secReg.style.display=(tipo.value==='registrado')?'block':'none';
    if(secMan) secMan.style.display=(tipo.value==='manual')?'block':'none';
    if(inpId)  inpId.required=(tipo.value==='registrado');
    if(inpNom) inpNom.required=(tipo.value==='manual');
}
document.querySelectorAll('input[name="cliente_tipo"]').forEach(function(r){r.addEventListener('change',toggleClienteTipo);});

// ── AUTOCOMPLETE USUARIOS ──
var acUserTimer=null;
function buscarUsuario(input){
    var q=input.value.trim();
    var drop=document.getElementById('ac_usuario_drop');
    var hidId=document.getElementById('id_usuario_v');
    var sel=document.getElementById('ac_usuario_sel');
    clearTimeout(acUserTimer);
    hidId.value='';
    if(sel){sel.style.display='none';}
    if(q.length<1){drop.innerHTML='';drop.style.display='none';return;}
    drop.innerHTML='<div class="ac-empty"><i class="fas fa-spinner fa-spin"></i> Buscando...</div>';
    drop.style.display='block';
    acUserTimer=setTimeout(function(){
        fetch('admin.php?accion=buscar_usuarios_ajax&q='+encodeURIComponent(q))
        .then(function(r){return r.json();})
        .then(function(data){
            drop.innerHTML='';
            if(data.length===0){drop.innerHTML='<div class="ac-empty">Sin resultados</div>';drop.style.display='block';return;}
            data.forEach(function(u){
                var item=document.createElement('div');
                item.className='ac-item';
                item.innerHTML='<div class="ac-nombre">'+u.nombre+'</div>'+
                    '<div class="ac-meta">'+u.correo+(u.dui?' &nbsp;·&nbsp; DUI: '+u.dui:'')+(u.telefono?' &nbsp;·&nbsp; Tel: '+u.telefono:'')+'</div>';
                item.addEventListener('mousedown',function(e){
                    e.preventDefault();
                    input.value=u.nombre;
                    hidId.value=u.id;
                    if(sel){sel.textContent='✓ '+u.nombre+' seleccionado';sel.style.display='block';}
                    drop.innerHTML='';drop.style.display='none';
                    recalcularTotal();
                });
                drop.appendChild(item);
            });
            drop.style.display='block';
        }).catch(function(){drop.innerHTML='<div class="ac-empty">Error al buscar.</div>';drop.style.display='block';});
    },250);
}

// ── AUTOCOMPLETE PRODUCTOS ──
var acTimers={};
var filaIdx=0;
function agregarFila(){
    var idx=filaIdx++;
    var tbody=document.getElementById('filasVenta');
    if(!tbody)return;
    var tr=document.createElement('tr');
    tr.id='fila_'+idx;
    tr.innerHTML=
        '<td><div class="ac-wrap">'+
            '<input type="text" class="ac-input" id="ac_input_'+idx+'" placeholder="Escribe para buscar..." autocomplete="off" oninput="buscarProducto(this,'+idx+')" style="margin-top:0;">'+
            '<input type="hidden" name="prod_id[]" id="prod_id_'+idx+'" value="">'+
            '<div class="ac-dropdown" id="ac_drop_'+idx+'"></div>'+
        '</div>'+
        '<div class="ac-selected" id="ac_sel_'+idx+'"></div></td>'+
        '<td id="precio_'+idx+'" style="color:var(--blue);font-weight:600;">—</td>'+
        '<td id="stock_'+idx+'">—</td>'+
        '<td><input type="number" class="input-cant" name="prod_cantidad[]" id="cant_'+idx+'" min="1" value="1" disabled onchange="recalcularFila('+idx+')" oninput="recalcularFila('+idx+')"></td>'+
        '<td id="sub_'+idx+'" style="font-weight:600;color:var(--dark);">$0.00</td>'+
        '<td><button type="button" class="btn-danger" style="padding:4px 9px;" onclick="quitarFila('+idx+')"><i class="fas fa-times"></i></button></td>';
    tbody.appendChild(tr);
    document.getElementById('ac_input_'+idx).focus();
    recalcularTotal();
}

function buscarProducto(input,idx){
    var q=input.value.trim();
    var drop=document.getElementById('ac_drop_'+idx);
    if(!drop)return;
    clearTimeout(acTimers[idx]);
    if(q.length<1){drop.innerHTML='';drop.style.display='none';return;}
    drop.innerHTML='<div class="ac-empty"><i class="fas fa-spinner fa-spin"></i> Buscando...</div>';
    drop.style.display='block';
    acTimers[idx]=setTimeout(function(){
        fetch('admin.php?accion=buscar_productos_ajax&q='+encodeURIComponent(q))
        .then(function(r){return r.json();})
        .then(function(data){
            drop.innerHTML='';
            if(data.length===0){drop.innerHTML='<div class="ac-empty">Sin resultados para "'+q+'"</div>';drop.style.display='block';return;}
            data.forEach(function(prod){
                var item=document.createElement('div');
                item.className='ac-item';
                item.innerHTML='<div class="ac-nombre">'+prod.nombre+'</div><div class="ac-meta">$'+prod.precio.toFixed(2)+' &nbsp;·&nbsp; Stock: '+prod.stock+' uds</div>';
                item.addEventListener('mousedown',function(e){e.preventDefault();seleccionarProducto(idx,prod);});
                drop.appendChild(item);
            });
            drop.style.display='block';
        }).catch(function(){drop.innerHTML='<div class="ac-empty">Error al buscar.</div>';drop.style.display='block';});
    },250);
}

function seleccionarProducto(idx,prod){
    var input=document.getElementById('ac_input_'+idx);
    var drop=document.getElementById('ac_drop_'+idx);
    var sel=document.getElementById('ac_sel_'+idx);
    var hidId=document.getElementById('prod_id_'+idx);
    var cant=document.getElementById('cant_'+idx);
    input.value=prod.nombre; hidId.value=prod.id;
    document.getElementById('precio_'+idx).textContent='$'+prod.precio.toFixed(2);
    document.getElementById('stock_'+idx).textContent=prod.stock+' uds';
    cant.disabled=false; cant.max=prod.stock; cant.value=1;
    cant.dataset.precio=prod.precio;
    document.getElementById('sub_'+idx).textContent='$'+prod.precio.toFixed(2);
    if(sel){sel.textContent='✓ '+prod.nombre;sel.style.display='block';}
    drop.innerHTML='';drop.style.display='none';
    recalcularTotal();
}

function recalcularFila(idx){
    var cant=document.getElementById('cant_'+idx);
    var subEl=document.getElementById('sub_'+idx);
    var precio=parseFloat(cant.dataset.precio)||0;
    var qty=parseInt(cant.value)||0;
    subEl.textContent='$'+(precio*qty).toFixed(2);
    recalcularTotal();
}

function recalcularTotal(){
    var total=0;
    document.querySelectorAll('[id^="sub_"]').forEach(function(el){total+=parseFloat(el.textContent.replace('$',''))||0;});
    var disp=document.getElementById('totalDisplay');
    var btn=document.getElementById('btnRegistrar');
    if(disp)disp.textContent='$'+total.toFixed(2);
    if(btn)btn.disabled=(total<=0);
}

function quitarFila(idx){var f=document.getElementById('fila_'+idx);if(f){f.remove();recalcularTotal();}}

document.addEventListener('click',function(e){
    if(!e.target.closest('.ac-wrap')){
        document.querySelectorAll('.ac-dropdown').forEach(function(d){d.style.display='none';});
    }
});

(function(){var tb=document.getElementById('filasVenta');if(tb)agregarFila();})();

// ════════════════════════════════════════════════════════════
//  NOTIFICACIÓN DE NUEVOS PEDIDOS — Polling cada 30 segundos
//  Compara el id del último pedido pendiente con el registrado
//  al cargar la página. Si hay uno nuevo, muestra alerta.
// ════════════════════════════════════════════════════════════
var _ultimoIdConocido = <?= (int)$ultimoPedidoActual ?>;
var _totalPendConocido = <?= (int)$ventasPend ?>;

function irAVentas(){
    window.location.href='admin.php?accion=ventas';
}
function cerrarNotif(e){
    e.stopPropagation();
    document.getElementById('notifNuevoPedido').style.display='none';
}

function checkNuevosPedidos(){
    fetch('admin.php?accion=check_nuevos_pedidos_ajax')
    .then(function(r){ return r.json(); })
    .then(function(data){
        var nuevoUltimo = data.ultimo_id || 0;
        var nuevoTotal  = data.total     || 0;

        // Hay un id de pedido pendiente que no existía antes
        if(nuevoUltimo > _ultimoIdConocido && nuevoTotal > 0){
            var notif = document.getElementById('notifNuevoPedido');
            var texto = document.getElementById('notifTexto');
            texto.textContent = nuevoTotal === 1
                ? '¡Nuevo pedido pendiente! (#' + nuevoUltimo + ')'
                : '¡Tienes ' + nuevoTotal + ' pedidos pendientes!';
            notif.style.display = 'block';

            // Actualizar badge del sidebar
            var badge = document.getElementById('badgePendientes');
            if(badge){
                badge.textContent = nuevoTotal;
            } else {
                var link = document.getElementById('linkVentas');
                if(link){
                    var nb = document.createElement('span');
                    nb.id = 'badgePendientes';
                    nb.className = 'badge-sidebar';
                    nb.textContent = nuevoTotal;
                    link.appendChild(nb);
                }
            }

            // Ocultar automáticamente a los 8 segundos
            setTimeout(function(){
                notif.style.display='none';
            }, 8000);

            _ultimoIdConocido = nuevoUltimo;
        }
        _totalPendConocido = nuevoTotal;
    })
    .catch(function(){ /* silencioso — no interrumpir al admin */ });
}

// Iniciar polling cada 30 segundos
setInterval(checkNuevosPedidos, 30000);
</script>
</body>
</html>