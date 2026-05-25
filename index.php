<?php
require_once __DIR__ . '/session_init.php';
require_once __DIR__ . '/db.php';
$conn = db_connect();

// ============================================================
//  AJAX — SUGERENCIAS DE BÚSQUEDA (autocomplete en tiempo real)
// ============================================================
if (isset($_GET['sugerencias_ajax'])) {
    header('Content-Type: application/json; charset=utf-8');
    $q = trim($_GET['q'] ?? '');
    if (strlen($q) < 1) { echo json_encode([]); exit; }
    $q_like = '%' . $q . '%';
    $stmt = $conn->prepare(
        "SELECT id_Producto, nombre, precio, stock
         FROM Producto
         WHERE nombre LIKE ? AND stock > 0
         ORDER BY nombre ASC
         LIMIT 7"
    );
    $stmt->bind_param("s", $q_like);
    $stmt->execute();
    $res = $stmt->get_result();
    $out = [];
    while ($r = $res->fetch_assoc()) {
        $out[] = [
            'id'     => (int)$r['id_Producto'],
            'nombre' => $r['nombre'],
            'precio' => (float)$r['precio'],
            'stock'  => (int)$r['stock'],
        ];
    }
    $stmt->close();
    echo json_encode($out);
    exit;
}

// Filtros
$buscar     = $_GET['buscar']    ?? "";
$categoriaID = $_GET['categoria'] ?? "";
$mostrarProductos = ($buscar != "" || $categoriaID != "");

// Consulta de productos
if ($mostrarProductos) {
    $sql    = "SELECT * FROM Producto WHERE 1=1";
    $types  = "";
    $params = [];

    if ($buscar != "") {
        $sql    .= " AND nombre LIKE ?";
        $types  .= "s";
        $params[] = "%" . $buscar . "%";
    }
    if ($categoriaID != "") {
        $sql    .= " AND id_categoria = ?";
        $types  .= "i";
        $params[] = intval($categoriaID);
    }

    $stmtProd = $conn->prepare($sql);
    if ($types !== "") {
        $stmtProd->bind_param($types, ...$params);
    }
    $stmtProd->execute();
    $resProd = $stmtProd->get_result();
}

// Categorías
$resCat = $conn->query(
    "SELECT Categoria.*, COUNT(Producto.id_Producto) as total
     FROM Categoria
     LEFT JOIN Producto ON Categoria.id_categoria = Producto.id_categoria
     GROUP BY Categoria.id_categoria
     ORDER BY Categoria.nombre ASC"
);

// Novedades
$resNovedades = $conn->query(
    "SELECT id_Producto, nombre, descripcion, precio, imagen, stock
     FROM Producto
     WHERE stock > 0
     ORDER BY id_Producto DESC
     LIMIT 6"
);
$hayNovedades = ($resNovedades && $resNovedades->num_rows > 0);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">      
    <title>Moto Repuestos | Catálogo</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --dark: #1a1a1a; --blue: #0984e3; --gray: #f4f7f6; --red: #e63946; }
        body { font-family: 'Segoe UI', sans-serif; margin: 0; background: var(--gray); padding-top: 80px; }
        .navbar { position: fixed; top: 0; left: 0; right: 0; height: 70px; background: white; display: flex; align-items: center; justify-content: space-between; padding: 0 5%; box-shadow: 0 2px 10px rgba(0,0,0,0.1); z-index: 1000; }
        .nav-tools { display: flex; gap: 20px; align-items: center; }
        .btn-nav { background: none; border: none; font-size: 20px; cursor: pointer; color: var(--dark); position: relative; text-decoration: none; }
        #contadorCarrito { position: absolute; top: -8px; right: -12px; background: var(--red); color: white; font-size: 11px; padding: 2px 6px; border-radius: 50%; }

        .hero { background: var(--dark); color: white; padding: 50px 5%; text-align: center; }

        /* ── BUSCADOR CON SUGERENCIAS ── */
        .search-box { display: flex; max-width: 600px; margin: 20px auto 0; background: white; border-radius: 50px; padding: 5px; position: relative; }
        .search-box input { border: none; flex: 1; padding: 12px 20px; border-radius: 50px; outline: none; color: var(--dark); font-size: 15px; }
        .search-box button { background: var(--blue); color: white; border: none; padding: 0 25px; border-radius: 50px; cursor: pointer; white-space: nowrap; }
        .search-box button:hover { background: #0773c5; }

        /* Dropdown de sugerencias */
        .suggest-wrap { position: relative; flex: 1; display: flex; }
        .suggest-wrap input { flex: 1; border: none; padding: 12px 20px; border-radius: 50px; outline: none; color: var(--dark); font-size: 15px; }
        .suggest-drop {
            display: none;
            position: absolute;
            top: 100%;
            left: 0; right: 0;
            background: white;
            border-radius: 14px;
            margin-top: 6px;
            box-shadow: 0 8px 30px rgba(0,0,0,.18);
            z-index: 2000;
            overflow: hidden;
            max-height: 320px;
            overflow-y: auto;
        }
        .suggest-drop.visible { display: block; }
        .suggest-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 11px 18px;
            cursor: pointer;
            border-bottom: 1px solid #f5f5f5;
            transition: background .12s;
            text-decoration: none;
            color: var(--dark);
        }
        .suggest-item:last-child { border-bottom: none; }
        .suggest-item:hover { background: #f0f7ff; }
        .suggest-item .sug-icon { color: var(--blue); font-size: 13px; flex-shrink: 0; }
        .suggest-item .sug-nombre { font-size: 14px; font-weight: 600; }
        .suggest-item .sug-precio { font-size: 12px; color: var(--blue); font-weight: 700; margin-left: auto; flex-shrink: 0; }
        .suggest-empty { padding: 14px 18px; font-size: 13px; color: #aaa; text-align: center; }
        .suggest-footer { padding: 10px 18px; font-size: 12px; color: #888; text-align: center; border-top: 1px solid #f0f0f0; background: #fafafa; }

        .container { max-width: 1200px; margin: 0 auto; padding: 30px 20px; }
        .grid-categorias { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 20px; }
        .bloque-cat { background: white; border-radius: 15px; padding: 40px 20px; text-align: center; text-decoration: none; color: var(--dark); transition: 0.3s; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        .bloque-cat:hover { transform: translateY(-8px); background: var(--blue); color: white; }

        .grid-productos { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 20px; }
        .card { background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.06); display: flex; flex-direction: column; position: relative; }
        .card img { width: 100%; height: 200px; object-fit: contain; padding: 10px; background: #fff; }

        #carritoPanel { position: fixed; top: 0; right: -400px; width: 380px; height: 100%; background: white; box-shadow: -5px 0 20px rgba(0,0,0,0.2); transition: 0.4s; z-index: 2000; padding: 25px; overflow-y: auto; }
        #carritoPanel.activo { right: 0; }
        .overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); display: none; z-index: 1500; }

        .itemCarrito { display: flex; align-items: center; gap: 15px; padding: 12px 0; border-bottom: 1px solid #eee; }
        .img-carrito { width: 70px !important; height: 70px !important; object-fit: contain; border-radius: 8px; flex-shrink: 0; background: #f9f9f9; }
        .btn-pago { width: 100%; padding: 15px; background: var(--blue); color: white; border: none; border-radius: 8px; font-weight: bold; cursor: pointer; margin-top: 20px; }
        .btn-pago:disabled { background: #ccc; cursor: not-allowed; }

        .btn-whatsapp { position: fixed; bottom: 30px; right: 30px; background: #25d366; color: white; border-radius: 50px; padding: 15px 25px; text-decoration: none; font-weight: bold; box-shadow: 0 4px 12px rgba(0,0,0,0.2); z-index: 1000; display: flex; align-items: center; gap: 10px; }

        .btn-add { background: var(--dark); color: white; border: none; width: 100%; padding: 10px; cursor: pointer; border-radius: 6px; transition: background .2s; font-size: 14px; }
        .btn-add:hover:not(:disabled) { background: #333; }
        .btn-add:disabled { background: #ccc; cursor: not-allowed; }
        .btn-add.cargando { background: var(--blue); }
        .btn-add.agregado { background: #27ae60; }

        .badge-nuevo { position: absolute; top: 10px; left: 10px; background: var(--blue); color: white; font-size: 10px; font-weight: 700; padding: 3px 9px; border-radius: 20px; text-transform: uppercase; letter-spacing: .5px; z-index: 1; }
        .badge-agotado { position: absolute; top: 10px; right: 10px; background: var(--red); color: white; font-size: 10px; font-weight: 700; padding: 3px 9px; border-radius: 20px; text-transform: uppercase; z-index: 1; }

        .seccion-novedades { max-width: 1200px; margin: 0 auto; padding: 0 20px 10px; }
        .nov-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 18px; }
        .nov-header h2 { margin: 0; font-size: 22px; color: var(--dark); display: flex; align-items: center; gap: 10px; }
        .nov-header h2 span { background: var(--blue); color: white; font-size: 11px; padding: 3px 9px; border-radius: 20px; font-weight: 700; vertical-align: middle; }
        .nov-scroll { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 16px; }
        .nov-card { background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,.06); display: flex; flex-direction: column; position: relative; transition: transform .2s; }
        .nov-card:hover { transform: translateY(-4px); }
        .nov-card img { width: 100%; height: 160px; object-fit: contain; padding: 10px; background: white; }
        .nov-card-body { padding: 12px; text-align: center; flex: 1; display: flex; flex-direction: column; justify-content: space-between; }
        .nov-card-body h4 { margin: 0 0 5px; font-size: 13px; color: var(--dark); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .nov-card-body .precio { color: var(--blue); font-weight: 700; font-size: 15px; margin: 0 0 10px; }
        .nov-divider { border: none; border-top: 2px solid #f0f0f0; margin: 10px 0 25px; }
        .carrito-vacio { text-align: center; padding: 40px 20px; color: #aaa; }
        .carrito-vacio i { font-size: 48px; display: block; margin-bottom: 12px; }

        /* ── MENSAJES INFORMATIVOS ── */
        .info-banner {
            max-width: 1200px;
            margin: 20px auto 0;
            padding: 0 20px;
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }
        .info-msg {
            flex: 1;
            min-width: 260px;
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 13px 18px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 500;
        }
        .info-msg.whatsapp { background: #e8fdf0; color: #1a7a3d; border: 1px solid #b2efc8; }
        .info-msg.envio    { background: #e8f4fd; color: #1a5a8a; border: 1px solid #b3d7f5; }
        .info-msg i { font-size: 18px; flex-shrink: 0; }
        .info-msg a { color: inherit; font-weight: 700; }
        .info-msg a:hover { text-decoration: underline; }
    </style>
</head>
<body>

<div class="overlay" id="overlay" onclick="cerrarCarrito()"></div>

<nav class="navbar">
    <a href="index.php" style="text-decoration:none; color:black; font-weight:800; font-size:22px;">Moto Repuestos</a>
    <div class="nav-tools">
        <?php if (isset($_SESSION['id_usuario'])): ?>
            <a href="mis_pedidos.php" class="btn-nav" title="Mis pedidos"><i class="fas fa-box"></i></a>
            <a href="logout.php" class="btn-nav" style="color:var(--red);" title="Cerrar sesión"><i class="fas fa-sign-out-alt"></i></a>
        <?php else: ?>
            <a href="login.php" class="btn-nav" title="Iniciar sesión"><i class="fas fa-user-circle"></i></a>
        <?php endif; ?>
        <button class="btn-nav" onclick="abrirCarrito()" title="Ver carrito">🛒 <span id="contadorCarrito">0</span></button>
    </div>
</nav>

<header class="hero">
    <h1><?= $mostrarProductos ? "Repuestos de Motos y mas" : "¿Qué necesitas hoy?" ?></h1>

    <!-- ── BUSCADOR CON AUTOCOMPLETADO ── -->
    <form action="index.php" method="GET" class="search-box" id="formBusqueda" autocomplete="off">
        <div class="suggest-wrap">
            <input
                type="text"
                id="inputBuscar"
                name="buscar"
                placeholder="Pastillas de freno, Aceites, bujias..."
                value="<?= htmlspecialchars($buscar) ?>"
                oninput="mostrarSugerencias(this.value)"
                onkeydown="navSugerencias(event)"
                onfocus="if(this.value.length>0) mostrarSugerencias(this.value)"
            >
            <div class="suggest-drop" id="suggestDrop"></div>
        </div>
        <button type="submit"><i class="fas fa-search"></i></button>
    </form>
</header>

<!-- ── MENSAJES INFORMATIVOS ── -->
<div class="info-banner">
    <!-- Mensaje WhatsApp -->
    <div class="info-msg whatsapp">
        <i class="fab fa-whatsapp"></i>
        <span>¿Tienes dudas o necesitas ayuda?
            <a href="https://wa.me/50361163889" target="_blank">
                Contáctanos vía WhatsApp
            </a>
            — estamos para ayudarte.
        </span>
    </div>
    <!-- Mensaje de envíos -->
    <div class="info-msg envio">
        <i class="fas fa-truck"></i>
        <span>
            <strong>Envíos a domicilio</strong> disponibles.
            El costo varía según tu ubicación. Consúltanos antes de finalizar tu pedido.
        </span>
    </div>
</div>

<?php if (!$mostrarProductos && $hayNovedades): ?>

<div class="seccion-novedades" style="padding-top:30px;">
    <div class="nov-header">
        <h2><i class="fas fa-star" style="color:var(--blue);"></i> Novedades <span>NUEVO</span></h2>
        <small style="color:#aaa;">Últimos productos disponibles</small>
    </div>
    <div class="nov-scroll">
        <?php while ($nov = $resNovedades->fetch_assoc()): ?>
        <div class="nov-card">
            <span class="badge-nuevo">Nuevo</span>
            <img src="imagenes/<?= htmlspecialchars($nov['imagen']) ?>" alt="<?= htmlspecialchars($nov['nombre']) ?>" onerror="this.src='imagenes/default.jpg'">
            <div class="nov-card-body">
                <div>
                    <h4 title="<?= htmlspecialchars($nov['nombre']) ?>"><?= htmlspecialchars($nov['nombre']) ?></h4>
                    <p class="precio">$<?= number_format($nov['precio'], 2) ?></p>
                </div>
                <button class="btn-add"
                        onclick="agregarCarrito(<?= $nov['id_Producto'] ?>, this)"
                        <?= $nov['stock'] == 0 ? 'disabled' : '' ?>>
                    <?= $nov['stock'] == 0 ? 'Agotado' : 'Agregar' ?>
                </button>
            </div>
        </div>
        <?php endwhile; ?>
    </div>
    <hr class="nov-divider">
</div>

<?php endif; ?>

<div class="container">
    <?php if (!$mostrarProductos): ?>
        <!-- CATEGORÍAS -->
        <div class="grid-categorias">
            <?php while ($cat = $resCat->fetch_assoc()): ?>
                <a href="index.php?categoria=<?= $cat['id_categoria'] ?>" class="bloque-cat">
                    <i class="fas fa-layer-group" style="font-size:40px; margin-bottom:15px; display:block;"></i>
                    <h3><?= htmlspecialchars($cat['nombre']) ?></h3>
                    <p><?= $cat['total'] ?> Productos</p>
                </a>
            <?php endwhile; ?>
        </div>

    <?php else: ?>
        <!-- RESULTADOS DE BÚSQUEDA / CATEGORÍA -->
        <a href="index.php" style="color:var(--blue); text-decoration:none; font-weight:bold;">← Volver</a>
        <div class="grid-productos" style="margin-top:20px;">
            <?php
            if (isset($resProd) && $resProd->num_rows > 0):
                while ($p = $resProd->fetch_assoc()):
                    $agotado = ($p['stock'] == 0);
            ?>
                <div class="card">
                    <?php if ($agotado): ?>
                        <span class="badge-agotado">Agotado</span>
                    <?php endif; ?>
                    <img src="imagenes/<?= htmlspecialchars($p['imagen']) ?>" alt="Producto TyT" onerror="this.src='imagenes/default.jpg'">
                    <div class="card-body" style="padding:15px; text-align:center; flex-grow:1; display:flex; flex-direction:column; justify-content:space-between;">
                        <div>
                            <h4 style="margin:0;"><?= htmlspecialchars($p['nombre']) ?></h4>
                            <p style="font-size:12px; color:#666; margin:10px 0;"><?= htmlspecialchars($p['descripcion']) ?></p>
                        </div>
                        <div>
                            <p style="color:var(--blue); font-weight:bold; margin-bottom:10px;">$<?= number_format($p['precio'], 2) ?></p>
                            <button class="btn-add"
                                    onclick="agregarCarrito(<?= $p['id_Producto'] ?>, this)"
                                    <?= $agotado ? 'disabled' : '' ?>>
                                <?= $agotado ? 'Agotado' : 'Agregar' ?>
                            </button>
                        </div>
                    </div>
                </div>
            <?php endwhile;
            else: ?>
                <div style="grid-column: 1 / -1; text-align: center; padding: 50px; background: white; border-radius: 12px;">
                    <h3>No encontramos productos con esa búsqueda.</h3>
                    <p style="color:#888;">Intenta con otro término o <a href="index.php" style="color:var(--blue);">vuelve al inicio</a>.</p>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<!-- WhatsApp flotante -->
<a href="https://wa.me/50361163889" class="btn-whatsapp" target="_blank">
    <i class="fab fa-whatsapp" style="font-size:20px;"></i> ¿Necesitas ayuda?
</a>

<div id="carritoPanel">
    <div style="display:flex; justify-content:space-between; align-items:center;">
        <h2>Mi Carrito</h2>
        <button onclick="cerrarCarrito()" style="border:none; background:none; font-size:25px; cursor:pointer;">&times;</button>
    </div>
    <div id="contenidoCarrito"></div>
</div>

<script>
    let totalItems = 0;

    function abrirCarrito() {
        document.getElementById("carritoPanel").classList.add("activo");
        document.getElementById("overlay").style.display = "block";
        cargarCarrito();
    }
    function cerrarCarrito() {
        document.getElementById("carritoPanel").classList.remove("activo");
        document.getElementById("overlay").style.display = "none";
    }

    function cargarCarrito() {
        fetch("carrito.php")
            .then(res => res.json())
            .then(data => {
                if (data.cantidad === 0) {
                    document.getElementById("contenidoCarrito").innerHTML =
                        '<div class="carrito-vacio"><i class="fas fa-shopping-cart"></i>Tu carrito está vacío</div>';
                } else {
                    document.getElementById("contenidoCarrito").innerHTML = data.html;
                }
                document.getElementById("contadorCarrito").innerText = data.cantidad;
                totalItems = data.cantidad;
            })
            .catch(e => console.error("Error al cargar carrito", e));
    }

    function agregarCarrito(id, btn) {
        if (btn) {
            btn.disabled = true;
            btn.classList.add('cargando');
            btn.innerText = '...';
        }
        fetch("carrito.php", {
            method: "POST",
            headers: {"Content-Type": "application/x-www-form-urlencoded"},
            body: "accion=agregar&id=" + id
        })
        .then(res => res.json())
        .then(() => {
            cargarCarrito();
            abrirCarrito();
            if (btn) {
                btn.classList.remove('cargando');
                btn.classList.add('agregado');
                btn.innerText = '✓ Agregado';
                setTimeout(() => {
                    btn.classList.remove('agregado');
                    btn.innerText = 'Agregar';
                    btn.disabled = false;
                }, 1500);
            }
        })
        .catch(() => {
            if (btn) {
                btn.disabled = false;
                btn.classList.remove('cargando');
                btn.innerText = 'Agregar';
            }
        });
    }

    function cambiarCantidad(id, tipo) {
        fetch("carrito.php", {
            method: "POST",
            headers: {"Content-Type": "application/x-www-form-urlencoded"},
            body: "accion=" + tipo + "&id=" + id
        })
        .then(res => res.json())
        .then(() => cargarCarrito());
    }

    function eliminarProducto(id) {
        fetch("carrito.php", {
            method: "POST",
            headers: {"Content-Type": "application/x-www-form-urlencoded"},
            body: "accion=eliminar&id=" + id
        })
        .then(res => res.json())
        .then(() => cargarCarrito());
    }

    function irAPago() {
        if (totalItems > 0) window.location.href = "pago.php";
    }

    document.addEventListener("DOMContentLoaded", () => {
        cargarCarrito();
    });

    // ════════════════════════════════════════════════════════
    //  BUSCADOR CON SUGERENCIAS EN TIEMPO REAL
    // ════════════════════════════════════════════════════════
    var sugTimer = null;
    var sugActivo = -1;  // índice del item resaltado con teclado

    function mostrarSugerencias(q) {
        clearTimeout(sugTimer);
        var drop = document.getElementById('suggestDrop');
        sugActivo = -1;

        if (!q || q.trim().length < 1) {
            drop.classList.remove('visible');
            drop.innerHTML = '';
            return;
        }

        // Indicador de carga
        drop.innerHTML = '<div class="suggest-empty"><i class="fas fa-spinner fa-spin"></i> Buscando...</div>';
        drop.classList.add('visible');

        sugTimer = setTimeout(function () {
            fetch('index.php?sugerencias_ajax=1&q=' + encodeURIComponent(q.trim()))
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    drop.innerHTML = '';
                    if (!data || data.length === 0) {
                        drop.innerHTML = '<div class="suggest-empty">No se encontraron productos para "<b>' + escHtml(q) + '</b>"</div>';
                        drop.classList.add('visible');
                        return;
                    }
                    data.forEach(function (prod) {
                        var a = document.createElement('a');
                        a.className = 'suggest-item';
                        a.href = 'index.php?buscar=' + encodeURIComponent(prod.nombre);
                        a.innerHTML =
                            '<span class="sug-icon"><i class="fas fa-search"></i></span>' +
                            '<span class="sug-nombre">' + escHtml(prod.nombre) + '</span>' +
                            '<span class="sug-precio">$' + prod.precio.toFixed(2) + '</span>';
                        drop.appendChild(a);
                    });
                    // Pie: "ver todos los resultados"
                    var footer = document.createElement('div');
                    footer.className = 'suggest-footer';
                    footer.innerHTML = '<a href="index.php?buscar=' + encodeURIComponent(q.trim()) + '" style="color:var(--blue);text-decoration:none;font-weight:600;">' +
                        '<i class="fas fa-search"></i> Ver todos los resultados para "' + escHtml(q) + '"</a>';
                    drop.appendChild(footer);

                    drop.classList.add('visible');
                })
                .catch(function () {
                    drop.innerHTML = '<div class="suggest-empty">Error al buscar. Intenta de nuevo.</div>';
                    drop.classList.add('visible');
                });
        }, 220);
    }

    // Navegación con teclado (↑ ↓ Enter Escape)
    function navSugerencias(e) {
        var drop = document.getElementById('suggestDrop');
        var items = drop.querySelectorAll('.suggest-item');
        if (!drop.classList.contains('visible') || items.length === 0) return;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            sugActivo = Math.min(sugActivo + 1, items.length - 1);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            sugActivo = Math.max(sugActivo - 1, -1);
        } else if (e.key === 'Enter' && sugActivo >= 0) {
            e.preventDefault();
            items[sugActivo].click();
            return;
        } else if (e.key === 'Escape') {
            cerrarSugerencias();
            return;
        }
        items.forEach(function (it, i) {
            it.style.background = (i === sugActivo) ? '#e8f4fd' : '';
        });
        if (sugActivo >= 0) {
            document.getElementById('inputBuscar').value = items[sugActivo].querySelector('.sug-nombre').textContent;
        }
    }

    function cerrarSugerencias() {
        var drop = document.getElementById('suggestDrop');
        drop.classList.remove('visible');
        drop.innerHTML = '';
        sugActivo = -1;
    }

    // Cerrar al hacer clic fuera
    document.addEventListener('click', function (e) {
        if (!e.target.closest('.search-box')) {
            cerrarSugerencias();
        }
    });

    // Helper: escapar HTML para prevenir XSS en el dropdown
    function escHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }
</script>
</body>
</html>