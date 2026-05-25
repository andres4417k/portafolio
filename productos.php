<?php
require_once __DIR__ . '/session_init.php';
require_once __DIR__ . '/db.php';
$conn = db_connect();

// Capturamos la categoría o la búsqueda
$categoriaID = $_GET['categoria'] ?? "";
$buscar = $_GET['buscar'] ?? "";

// Preparamos la consulta SQL
$sql = "SELECT Producto.*, Categoria.nombre as nombre_cat 
        FROM Producto 
        LEFT JOIN Categoria ON Producto.id_categoria = Categoria.id_categoria 
        WHERE 1=1";

if($categoriaID != "") {
    $sql .= " AND Producto.id_categoria = '$categoriaID'";
}
if($buscar != "") {
    $sql .= " AND Producto.nombre LIKE '%$buscar%'";
}

$resultado = $conn->query($sql);

// Para mostrar el título de la sección
$tituloSeccion = "Todos los productos";
if($categoriaID != ""){
    $resCat = $conn->query("SELECT nombre FROM Categoria WHERE id_categoria = '$categoriaID'");
    if($catRow = $resCat->fetch_assoc()) $tituloSeccion = $catRow['nombre'];
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title><?php echo $tituloSeccion; ?> - TyT Products</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --dark: #1a1a1a; --blue: #0984e3; --gray: #f4f7f6; }
        body { font-family: 'Inter', sans-serif; margin: 0; background: var(--gray); padding-top: 80px; }
        
        .navbar {
            position: fixed; top: 0; width: 100%; background: white; 
            height: 70px; display: flex; align-items: center; 
            justify-content: space-between; padding: 0 5%;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1); z-index: 1000;
        }

        .container { max-width: 1200px; margin: 0 auto; padding: 20px; }
        
        .grid-productos {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 25px;
        }

        .card {
            background: white; border-radius: 15px; overflow: hidden;
            transition: 0.3s; box-shadow: 0 4px 6px rgba(0,0,0,0.05);
            display: flex; flex-direction: column; text-align: center;
        }

        .card:hover { transform: translateY(-5px); box-shadow: 0 10px 20px rgba(0,0,0,0.1); }
        .card img { width: 100%; height: 200px; object-fit: contain; background: #fafafa; }
        .card-body { padding: 15px; flex-grow: 1; }
        .precio { font-size: 20px; color: var(--blue); font-weight: bold; }
        
        .btn-add {
            background: var(--dark); color: white; border: none;
            width: 100%; padding: 12px; cursor: pointer; font-weight: bold;
        }
        .btn-add:hover { background: var(--blue); }

        .btn-volver { text-decoration: none; color: var(--blue); font-weight: bold; margin-bottom: 20px; display: inline-block; }
    </style>
</head>
<body>

    <nav class="navbar">
        <a href="index.php" style="text-decoration:none; color:black; font-weight:bold;">🏠 TyT Products</a>
        <div id="carritoIcono" onclick="window.location.href='index.php'" style="cursor:pointer;">
            🛒 <span id="contador">0</span>
        </div>
    </nav>

    <main class="container">
        <a href="index.php" class="btn-volver">← Volver a categorías</a>
        <h1><?php echo $tituloSeccion; ?></h1>
        <hr>

        <div class="grid-productos">
            <?php if($resultado->num_rows > 0): ?>
                <?php while($row = $resultado->fetch_assoc()): ?>
                    <div class="card">
                        <img src="imagenes/<?php echo $row['imagen']; ?>">
                        <div class="card-body">
                            <h3><?php echo $row['nombre']; ?></h3>
                            <p><?php echo $row['descripcion']; ?></p>
                            <div class="precio">$<?php echo $row['precio']; ?></div>
                        </div>
                        <button class="btn-add" onclick="agregarAlCarrito(<?php echo $row['id_Producto']; ?>)">
                            AGREGAR AL CARRITO
                        </button>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p>No se encontraron productos en esta sección.</p>
            <?php endif; ?>
        </div>
    </main>

    <script>
        function agregarAlCarrito(id) {
            // Aquí usas el mismo código FETCH que ya tienes en tu index original
            fetch("carrito.php", {
                method: "POST",
                headers: {"Content-Type": "application/x-www-form-urlencoded"},
                body: "accion=agregar&id=" + id
            })
            .then(res => res.json())
            .then(data => {
                alert("Producto añadido al carrito");
                document.getElementById("contador").innerText = data.cantidad;
            });
        }
    </script>
</body>
</html>