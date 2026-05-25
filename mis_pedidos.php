<?php
require_once __DIR__ . '/session_init.php';
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['id_usuario'])) {
    header("Location: login.php");
    exit;
}

$conn = db_connect();

$id_usuario = intval($_SESSION['id_usuario']); // SEGURIDAD: forzar entero

/*
 * CORRECCIÓN PRINCIPAL:
 * El problema original era doble:
 *
 * 1. INNER JOIN con Pago: si un pedido no tiene registro en la tabla Pago
 *    (porque fue creado sin pasar por el flujo de pago, o Pago fue eliminado),
 *    el pedido desaparece completamente de la vista del usuario.
 *    → Solución: LEFT JOIN con Pago para que los pedidos aparezcan siempre.
 *
 * 2. Se mostraba Pago.estado_pago, pero admin.php actualiza Pedido.estado_pedido.
 *    Nunca eran el mismo campo, por eso los cambios del admin no se reflejaban.
 *    → Solución: mostrar Pedido.estado_pedido como estado principal,
 *      y Pago.metodo_pago solo como dato adicional (si existe).
 *
 * 3. SQL Injection: $id_usuario se interpolaba directo en la query.
 *    → Solución: prepared statement con bind_param.
 */
$stmt = $conn->prepare("
    SELECT
        Pedido.id_pedido,
        DATE_FORMAT(Pedido.fecha_pedido, '%d/%m/%Y %H:%i') AS fecha_pedido,
        Pedido.total,
        Pedido.estado_pedido,
        Pedido.direccionEnvio,
        Pago.metodo_pago
    FROM Pedido
    LEFT JOIN Pago ON Pedido.id_pedido = Pago.id_pedido
    WHERE Pedido.id_usuario = ?
    ORDER BY Pedido.fecha_pedido DESC
");
$stmt->bind_param("i", $id_usuario);
$stmt->execute();
$resultadoPedidos = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Mis Pedidos - Tyt Products</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background-color: #f4f4f4; }
        .contenedor { max-width: 800px; margin: 0 auto; background: white; padding: 20px; border-radius: 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
        .pedido-card { border: 1px solid #ddd; margin-bottom: 20px; border-radius: 8px; overflow: hidden; }
        .pedido-header { background: #222; color: white; padding: 15px; display: flex; justify-content: space-between; align-items: center; }
        .estado { padding: 4px 12px; border-radius: 15px; font-size: 13px; text-transform: uppercase; font-weight: bold; }
        .Pendiente  { background: #ff9800; }
        .Aprobado   { background: #4caf50; }
        .Rechazado  { background: #f44336; }
        .Cancelado  { background: #f44336; }
        .productos-lista { padding: 15px; background: #fff; }
        .producto-item { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px dashed #ccc; }
        .producto-item:last-child { border-bottom: none; }
        .btn-back { display: inline-block; margin-bottom: 15px; color: #007bff; text-decoration: none; }
    </style>
</head>
<body>

<div class="contenedor">
    <a href="index.php" class="btn-back">← Volver a la tienda</a>
    <h2>Mis Pedidos Realizados</h2>

    <?php if ($resultadoPedidos->num_rows == 0): ?>
        <div style="text-align:center; padding: 40px;">
            <p style="font-size: 18px; color: #666;">No tienes pedidos registrados en este momento.</p>
        </div>
    <?php else: ?>

        <?php while ($pedido = $resultadoPedidos->fetch_assoc()): ?>
            <div class="pedido-card">
                <div class="pedido-header">
                    <div>
                        <strong>Pedido #<?= $pedido['id_pedido'] ?></strong><br>
                        <span style="font-size: 12px; opacity: 0.8;"><?= $pedido['fecha_pedido'] ?></span>
                    </div>

                    <!-- CORRECCIÓN: ahora muestra estado_pedido (el que actualiza el admin) -->
                    <div class="estado <?= htmlspecialchars($pedido['estado_pedido']) ?>">
                        <?= htmlspecialchars($pedido['estado_pedido']) ?>
                    </div>

                    <div style="text-align:right;">
                        <strong>$<?= number_format($pedido['total'], 2) ?></strong><br>
                        <!-- metodo_pago puede ser null si no hay registro en Pago -->
                        <span style="font-size: 12px;">
                            <?= $pedido['metodo_pago'] ? htmlspecialchars($pedido['metodo_pago']) : 'N/A' ?>
                        </span>
                    </div>
                </div>

                <div class="productos-lista">
                    <?php
                    // SEGURIDAD: prepared statement en lugar de interpolación directa
                    $stmtDet = $conn->prepare(
                        "SELECT dp.cantidad, dp.subtotal, p.nombre
                         FROM DetallePedido dp
                         JOIN Producto p ON dp.id_producto = p.id_producto
                         WHERE dp.id_pedido = ?"
                    );
                    $id_p = $pedido['id_pedido'];
                    $stmtDet->bind_param("i", $id_p);
                    $stmtDet->execute();
                    $detalles = $stmtDet->get_result();

                    if ($detalles->num_rows === 0): ?>
                        <p style="color:#aaa; font-size:13px; margin:0;">Sin productos registrados.</p>
                    <?php else: ?>
                        <?php while ($d = $detalles->fetch_assoc()): ?>
                            <div class="producto-item">
                                <span><?= $d['cantidad'] ?>x <?= htmlspecialchars($d['nombre']) ?></span>
                                <span>$<?= number_format($d['subtotal'], 2) ?></span>
                            </div>
                        <?php endwhile; ?>
                    <?php endif; ?>

                    <?php if (!empty($pedido['direccionEnvio'])): ?>
                        <p style="margin:10px 0 0; font-size:12px; color:#888;">
                            📍 <?= htmlspecialchars($pedido['direccionEnvio']) ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endwhile; ?>

    <?php endif; ?>
</div>

</body>
</html>