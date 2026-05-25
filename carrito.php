<?php
require_once __DIR__ . '/session_init.php';
require_once __DIR__ . '/db.php';
$conn = db_connect();

if(!isset($_SESSION['id_usuario'])){
    echo json_encode(["html"=>"<p style='text-align:center;'>Inicia sesión</p>","cantidad"=>0]);
    exit;
}

$id_u = $_SESSION['id_usuario'];

// Obtener Carrito (La nueva base usa fecha_actualizacion automática)
$resCarro = $conn->query("SELECT id_carrito FROM Carrito WHERE id_usuario = $id_u");
if($resCarro->num_rows > 0){
    $id_c = $resCarro->fetch_assoc()['id_carrito'];
} else {
    $conn->query("INSERT INTO Carrito(id_usuario) VALUES($id_u)");
    $id_c = $conn->insert_id;
}

$accion = $_POST['accion'] ?? "";
$id_p = $_POST['id'] ?? "";

// Acciones
if(($accion == "agregar" || $accion == "mas") && $id_p != ""){
    $p = $conn->query("SELECT stock, precio FROM Producto WHERE id_Producto=$id_p")->fetch_assoc();
    $check = $conn->query("SELECT cantidad FROM Item_carro WHERE id_carrito=$id_c AND id_producto=$id_p");
    
    if($check->num_rows > 0){
        $cant = $check->fetch_assoc()['cantidad'];
        if($cant < $p['stock']) $conn->query("UPDATE Item_carro SET cantidad=cantidad+1 WHERE id_carrito=$id_c AND id_producto=$id_p");
    } else {
        $conn->query("INSERT INTO Item_carro(cantidad, subtotal, id_carrito, id_producto) VALUES(1, {$p['precio']}, $id_c, $id_p)");
    }
}
if($accion == "menos") $conn->query("UPDATE Item_carro SET cantidad=cantidad-1 WHERE id_carrito=$id_c AND id_producto=$id_p AND cantidad > 1");
if($accion == "eliminar") $conn->query("DELETE FROM Item_carro WHERE id_carrito=$id_c AND id_producto=$id_p");

// Generar HTML
$res = $conn->query("SELECT P.nombre, P.precio, P.imagen, I.cantidad, I.id_producto FROM Item_carro I JOIN Producto P ON P.id_Producto = I.id_producto WHERE I.id_carrito=$id_c");

$html = ""; $total = 0; $cantTotal = 0;

if($res->num_rows == 0){
    $html = "<p style='text-align:center; padding:30px; color:#999;'>Vacio</p>";
} else {
    while($r = $res->fetch_assoc()){
        $total += ($r['precio'] * $r['cantidad']);
        $cantTotal += $r['cantidad'];
        $html .= "<div class='itemCarrito'>
            <img src='imagenes/{$r['imagen']}' class='img-carrito'>
            <div class='info-item' style='flex:1;'>
                <b>{$r['nombre']}</b>
                <p style='color:#0984e3; margin:2px 0;'>\${$r['precio']}</p>
                <div class='controles-cantidad'>
                    <button onclick='cambiarCantidad({$r['id_producto']},\"menos\")'>-</button>
                    <span>{$r['cantidad']}</span>
                    <button onclick='cambiarCantidad({$r['id_producto']},\"mas\")'>+</button>
                </div>
                <button onclick='eliminarProducto({$r['id_producto']})' style='color:red; background:none; border:none; cursor:pointer; font-size:11px; text-decoration:underline;'>Eliminar</button>
            </div>
        </div>";
    }
    $html .= "<div style='margin-top:15px; font-weight:bold; display:flex; justify-content:space-between;'><span>Total:</span><span>\$".number_format($total,2)."</span></div>";
}

$disabled = ($cantTotal > 0) ? "" : "disabled";
$html .= "<button onclick='irAPago()' class='btn-pago' $disabled>PROCESAR PAGO</button>";

echo json_encode(["html" => $html, "cantidad" => $cantTotal]);