<?php
require_once __DIR__ . '/session_init.php';
require_once __DIR__ . '/db.php';

if(!isset($_SESSION['id_usuario'])){
    header("Location: login.php");
    exit;
}

$conn = db_connect();

$id_usuario = $_SESSION['id_usuario'];

/* 1. OBTENER DATOS DEL USUARIO */
$resUser = $conn->query("SELECT * FROM Usuario WHERE id_usuario = $id_usuario");
$userData = $resUser->fetch_assoc();

/* 2. OBTENER CARRITO */
$resCarro = $conn->query("SELECT id_carrito FROM Carrito WHERE id_usuario = $id_usuario");
if($resCarro->num_rows == 0){
    echo "<script>alert('Tu carrito está vacío'); window.location='index.php';</script>";
    exit;
}
$id_carrito = $resCarro->fetch_assoc()['id_carrito'];

/* 3. OBTENER PRODUCTOS Y VALIDAR TOTAL */
$resProd = $conn->query("
    SELECT P.id_Producto, P.nombre, P.precio, P.stock, I.cantidad
    FROM Item_carro I
    JOIN Producto P ON P.id_Producto = I.id_producto
    WHERE I.id_carrito = $id_carrito
");

if($resProd->num_rows == 0) {
    header("Location: index.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Confirmar Pedido | TyT Products</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --blue: #0984e3; --dark: #1a1a1a; --gray: #f4f7f6; --green: #27ae60; }
        body { font-family: 'Segoe UI', sans-serif; background: var(--gray); margin: 0; padding: 40px 20px; }
        .checkout-container { max-width: 900px; margin: 0 auto; display: grid; grid-template-columns: 1fr 350px; gap: 30px; }
        .card { background: white; padding: 25px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        h2 { margin-top: 0; color: var(--dark); border-bottom: 2px solid var(--gray); padding-bottom: 10px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: 600; font-size: 14px; }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 6px; box-sizing: border-box; }
        .summary-item { display: flex; justify-content: space-between; margin-bottom: 10px; font-size: 14px; }
        .btn-confirmar { width: 100%; background: var(--blue); color: white; border: none; padding: 15px; border-radius: 8px; font-weight: bold; cursor: pointer; font-size: 16px; transition: 0.3s; }
        .btn-confirmar:hover { background: #0773c5; }
        .alert-stock { color: #d63031; font-size: 12px; font-weight: bold; }

        /* ── MENSAJE DE TRANSFERENCIA MEJORADO ── */
        #infoTransferencia {
            display: none;
            background: #e3f2fd;
            border-radius: 10px;
            margin-top: 16px;
            border-left: 4px solid var(--blue);
            overflow: hidden;
        }
        .transfer-header {
            background: var(--blue);
            color: white;
            padding: 12px 18px;
            font-size: 14px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .transfer-body {
            padding: 16px 18px;
        }
        .transfer-step {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            margin-bottom: 14px;
        }
        .transfer-step:last-child { margin-bottom: 0; }
        .step-num {
            background: var(--blue);
            color: white;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 700;
            flex-shrink: 0;
            margin-top: 1px;
        }
        .step-text {
            font-size: 13px;
            color: #1a3a5c;
            line-height: 1.5;
        }
        .step-text strong { color: var(--dark); }
        .transfer-wa-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-top: 14px;
            padding: 10px 18px;
            background: #25d366;
            color: white;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 700;
            font-size: 13px;
            width: 100%;
            box-sizing: border-box;
            justify-content: center;
            transition: background .2s;
        }
        .transfer-wa-btn:hover { background: #1db656; }
        .transfer-nota {
            margin-top: 12px;
            font-size: 11px;
            color: #888;
            background: white;
            border-radius: 6px;
            padding: 8px 12px;
            border: 1px solid #dde8f5;
        }
        .transfer-nota i { color: var(--blue); margin-right: 4px; }
    </style>
</head>
<body>

<div class="checkout-container">
    <div class="card">
        <h2><i class="fas fa-truck"></i> Datos de Entrega</h2>
        <form method="POST" id="formPago">
            <div class="form-group">
                <label>Dirección Exacta</label>
                <input name="direccion" value="<?php echo htmlspecialchars($userData['direccion']); ?>" required placeholder="Calle, pasaje, # de casa">
            </div>
            <div class="form-group">
                <label>Punto de Referencia</label>
                <input name="referencia" required placeholder="Ej: Frente al parque central">
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                <div class="form-group">
                    <label>Municipio</label>
                    <input name="municipio" required>
                </div>
                <div class="form-group">
                    <label>Departamento</label>
                    <input name="departamento" required>
                </div>
            </div>
            <div class="form-group">
                <label>Teléfono de Contacto</label>
                <input name="telefono" value="<?php echo htmlspecialchars($userData['telefono']); ?>" required>
            </div>

            <h2 style="margin-top:30px;"><i class="fas fa-credit-card"></i> Método de Pago</h2>
            <select name="metodo" id="metodo" onchange="toggleTransferencia()" style="padding: 12px; font-size: 15px;">
                <option value="contraentrega">Efectivo / Contra entrega</option>
                <option value="transferencia">Transferencia Bancaria</option>
            </select>

            <!-- ── MENSAJE DE TRANSFERENCIA COMPLETO ── -->
            <div id="infoTransferencia">
                <div class="transfer-header">
                    <i class="fas fa-university"></i>
                    Instrucciones para pago por Transferencia
                </div>
                <div class="transfer-body">
                    <div class="transfer-step">
                        <div class="step-num">1</div>
                        <div class="step-text">
                            <strong>Solicita los datos bancarios</strong><br>
                            Comunícate con nosotros al número
                            <strong>6116-3889</strong> para recibir el número de cuenta,
                            banco y nombre del beneficiario donde realizar la transferencia.
                        </div>
                    </div>
                    <div class="transfer-step">
                        <div class="step-num">2</div>
                        <div class="step-text">
                            <strong>Realiza la transferencia</strong><br>
                            Transfiere el monto exacto de tu pedido
                            (<strong id="montoTransfer">$0.00</strong>)
                            con tu banco, banca en línea o app de pagos.
                        </div>
                    </div>
                    <div class="transfer-step">
                        <div class="step-num">3</div>
                        <div class="step-text">
                            <strong>Envía el comprobante de pago</strong><br>
                            Una vez realizada la transferencia, envía la foto o captura
                            del comprobante al mismo número
                            <strong>6116-3889</strong> para que confirmemos y procesemos
                            tu pedido.
                        </div>
                    </div>

                    <a href="https://wa.me/50361163889" target="_blank" class="transfer-wa-btn">
                        <i class="fab fa-whatsapp" style="font-size:18px;"></i>
                        Contactar al 6116-3889 por WhatsApp
                    </a>

                    <div class="transfer-nota">
                        <i class="fas fa-info-circle"></i>
                        Tu pedido será confirmado y preparado una vez que recibamos
                        y verifiquemos el comprobante de pago.
                    </div>
                </div>
            </div>
            <!-- ── FIN MENSAJE TRANSFERENCIA ── -->

            <div style="margin-top: 30px;">
                <button name="confirmar" class="btn-confirmar">FINALIZAR COMPRA</button>
            </div>
        </form>
    </div>

    <div class="card" style="height: fit-content;">
        <h2 style="font-size: 18px;">Resumen</h2>
        <?php 
        $totalFinal = 0;
        $itemsParaGuardar = [];
        while($row = $resProd->fetch_assoc()): 
            $sub = $row['precio'] * $row['cantidad'];
            $totalFinal += $sub;
            $itemsParaGuardar[] = $row;
            $errorStock = ($row['cantidad'] > $row['stock']) ? true : false;
        ?>
            <div class="summary-item">
                <span><?php echo $row['cantidad']; ?>x <?php echo htmlspecialchars($row['nombre']); ?></span>
                <span>$<?php echo number_format($sub, 2); ?></span>
            </div>
            <?php if($errorStock): ?>
                <p class="alert-stock">¡Solo hay <?php echo $row['stock']; ?> disponibles!</p>
            <?php endif; ?>
        <?php endwhile; ?>

        <div style="border-top: 2px solid var(--gray); margin-top: 15px; padding-top: 15px; display: flex; justify-content: space-between; font-weight: 800; font-size: 18px;">
            <span>Total:</span>
            <span style="color: var(--blue);" id="totalResumen">$<?php echo number_format($totalFinal, 2); ?></span>
        </div>
        <p style="font-size: 11px; color: #888; margin-top: 15px; text-align: center;">
            Al confirmar, aceptas los términos de envío y política de TyT Products.
        </p>
    </div>
</div>

<script>
var _totalPedido = '<?= number_format($totalFinal, 2) ?>';

function toggleTransferencia(){
    var m = document.getElementById("metodo").value;
    var box = document.getElementById("infoTransferencia");
    var montoEl = document.getElementById("montoTransfer");

    if(m === "transferencia"){
        box.style.display = "block";
        if(montoEl) montoEl.textContent = "$" + _totalPedido;
    } else {
        box.style.display = "none";
    }
}

// Si al cargar la página ya está seleccionada la transferencia, mostrar
document.addEventListener("DOMContentLoaded", function(){
    toggleTransferencia();
});
</script>

<?php
if(isset($_POST['confirmar'])){
    $direccion   = trim($_POST['direccion']   ?? '');
    $referencia  = trim($_POST['referencia']  ?? '');
    $telefono    = trim($_POST['telefono']    ?? '');
    $municipio   = trim($_POST['municipio']   ?? '');
    $departamento= trim($_POST['departamento']?? '');
    $metodo      = trim($_POST['metodo']      ?? '');

    if($direccion === '' || $referencia === '' || $telefono === '' || $municipio === '' || $departamento === '' || $metodo === ''){
        echo "<script>alert('Por favor completa todos los campos.');</script>";
    } else {
        $direccionCompleta = "Dir: $direccion | Ref: $referencia | Mun: $municipio | Dep: $departamento | Tel: $telefono";

        $conn->begin_transaction();

        try {
            // 1. Insertar Pedido
            $stmtP = $conn->prepare(
                "INSERT INTO Pedido (total, direccionEnvio, id_usuario, estado_pedido, tipo_venta, cliente_tipo)
                 VALUES (?, ?, ?, 'Pendiente', 'domicilio', 'registrado')"
            );
            $stmtP->bind_param("dsi", $totalFinal, $direccionCompleta, $id_usuario);
            $stmtP->execute();
            $id_pedido = $conn->insert_id;

            // 2. Insertar Detalle y Actualizar Stock
            $stmtD = $conn->prepare("INSERT INTO DetallePedido (cantidad, precioUnitario, subtotal, id_pedido, id_producto) VALUES (?, ?, ?, ?, ?)");
            $stmtS = $conn->prepare("UPDATE Producto SET stock = stock - ? WHERE id_Producto = ?");

            foreach($itemsParaGuardar as $item){
                if($item['cantidad'] > $item['stock']){
                    throw new Exception("Stock insuficiente para: " . $item['nombre']);
                }

                $sub = $item['precio'] * $item['cantidad'];
                $stmtD->bind_param("iddii", $item['cantidad'], $item['precio'], $sub, $id_pedido, $item['id_Producto']);
                $stmtD->execute();

                $stmtS->bind_param("ii", $item['cantidad'], $item['id_Producto']);
                $stmtS->execute();
            }

            // 3. Insertar Pago
            $metodoEtiqueta = ($metodo === 'transferencia') ? 'Transferencia' : 'Contra entrega';

            $stmtPago = $conn->prepare("INSERT INTO Pago (monto, metodo_pago, id_pedido, estado_pago) VALUES (?, ?, ?, 'Pendiente')");
            $stmtPago->bind_param("dsi", $totalFinal, $metodoEtiqueta, $id_pedido);
            $stmtPago->execute();

            // 4. Limpiar Carrito
            $conn->query("DELETE FROM Item_carro WHERE id_carrito = $id_carrito");

            $conn->commit();

            // Mensaje de éxito personalizado según método de pago
            if($metodo === 'transferencia'){
                echo "<script>
                    alert('¡Pedido #$id_pedido registrado correctamente!\\n\\n" .
                         "Recuerda enviarnos el comprobante de tu transferencia al\\n" .
                         "WhatsApp 6116-3889 para confirmar tu pedido.\\n\\n" .
                         "¡Gracias por tu compra!');
                    window.location='index.php';
                </script>";
            } else {
                echo "<script>alert('¡Pedido realizado con éxito!'); window.location='index.php';</script>";
            }

        } catch (Exception $e) {
            $conn->rollback();
            echo "<script>alert('Error: " . addslashes($e->getMessage()) . "');</script>";
        }
    }
}
?>
</body>
</html>