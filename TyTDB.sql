-- ============================================================
-- TyTDB · Motorepuestos (negocio de repuestos y accesorios para motos)
-- Instalación limpia. Si ya tienes datos, usa el auto-ajuste en db.php
-- o haz copia de seguridad antes de ejecutar DROP DATABASE.
-- ============================================================

DROP DATABASE IF EXISTS TyTDB;
CREATE DATABASE TyTDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE TyTDB;

-- Administración del negocio (dueño / encargado de tienda — no hay tabla Empleados en este proyecto)
CREATE TABLE Administrador(
    id_admin INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    correo VARCHAR(100) NOT NULL UNIQUE,
    contraseña VARCHAR(255) NOT NULL,
    UNIQUE KEY uq_admin_nombre (nombre)
);

CREATE TABLE Usuario(
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    correo VARCHAR(100) NOT NULL UNIQUE,
    contraseña VARCHAR(255) NOT NULL,
    dui VARCHAR(20) NULL,
    telefono VARCHAR(50) NULL,
    direccion VARCHAR(120) NULL,
    UNIQUE KEY uq_usuario_nombre (nombre)
);

CREATE TABLE Categoria(
    id_categoria INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL,
    descripcion VARCHAR(200) NULL
);

CREATE TABLE Producto(
    id_Producto INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    descripcion VARCHAR(255) NULL,
    precio DECIMAL(10,2) NOT NULL,
    stock INT NOT NULL DEFAULT 0,
    imagen VARCHAR(350) NULL,
    id_categoria INT NULL,
    FOREIGN KEY (id_categoria) REFERENCES Categoria(id_categoria)
        ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE TABLE Pedido(
    id_pedido INT AUTO_INCREMENT PRIMARY KEY,
    fecha_pedido DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    total DECIMAL(10,2) NOT NULL DEFAULT 0,
    direccionEnvio VARCHAR(255) NULL,
    id_usuario INT NULL,
    estado_pedido VARCHAR(30) NOT NULL DEFAULT 'Pendiente',
    tipo_venta VARCHAR(20) NOT NULL DEFAULT 'domicilio',
    cliente_tipo VARCHAR(20) NOT NULL DEFAULT 'registrado',
    nombre_cliente VARCHAR(120) NULL,
    dui_cliente VARCHAR(20) NULL,
    telefono_cliente VARCHAR(30) NULL,
    correo_cliente VARCHAR(120) NULL,
    direccion_cliente VARCHAR(255) NULL,
    CONSTRAINT fk_motorep_pedido_usuario FOREIGN KEY (id_usuario) REFERENCES Usuario(id_usuario)
        ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE TABLE Pago(
    id_pago INT AUTO_INCREMENT PRIMARY KEY,
    fecha_pago DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    monto DECIMAL(10,2) NOT NULL,
    metodo_pago VARCHAR(50) NULL,
    estado_pago VARCHAR(30) NULL,
    id_pedido INT NOT NULL,
    FOREIGN KEY (id_pedido) REFERENCES Pedido(id_pedido)
        ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE Carrito(
    id_carrito INT AUTO_INCREMENT PRIMARY KEY,
    fecha_creacion DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    total DECIMAL(10,2) NULL DEFAULT 0,
    id_usuario INT NOT NULL,
    FOREIGN KEY (id_usuario) REFERENCES Usuario(id_usuario)
        ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE Item_carro(
    id_itemCar INT AUTO_INCREMENT PRIMARY KEY,
    cantidad INT NOT NULL DEFAULT 1,
    subtotal DECIMAL(10,2) NOT NULL,
    id_carrito INT NOT NULL,
    id_producto INT NOT NULL,
    FOREIGN KEY (id_carrito) REFERENCES Carrito(id_carrito)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_producto) REFERENCES Producto(id_Producto)
        ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE DetallePedido(
    id_detallePedido INT AUTO_INCREMENT PRIMARY KEY,
    cantidad INT NOT NULL,
    precioUnitario DECIMAL(10,2) NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    id_pedido INT NOT NULL,
    id_producto INT NOT NULL,
    FOREIGN KEY (id_pedido) REFERENCES Pedido(id_pedido)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_producto) REFERENCES Producto(id_Producto)
        ON DELETE RESTRICT ON UPDATE CASCADE
);

-- ============================================================
-- Datos demo: Taller & repuestos "TyT Moto Centro" (ficticio, coherente)
-- Contraseña admin: 123456 | Clientes demo: moto2026
-- ============================================================

INSERT INTO Administrador (nombre, correo, contraseña) VALUES
('Carlos Méndez', 'admin@gmail.com', '$2y$10$Qb696ktTNM2bqRMfQQc6BuxZGlT4ABkdySrqMtGxpx2pZ5p6hpT66');

-- Clientes registrados en la tienda de motos
INSERT INTO Usuario (nombre, correo, contraseña, dui, telefono, direccion) VALUES
('Miguel Rivas', 'miguel.rivas@email.com', '$2y$10$akA4k9PxDVk88HSND2VkheBdqi5XMWdlRFLZww3qYG79uzPD3/OH2',
 '02876543-1', '7856-2143', 'Calle Arce 145, Col. Escalón, San Salvador'),
('Andrea Hernández', 'andrea.hernandez@email.com', '$2y$10$akA4k9PxDVk88HSND2VkheBdqi5XMWdlRFLZww3qYG79uzPD3/OH2',
 '03452198-7', '6122-8890', 'Av. La Capilla 88, Santa Tecla, La Libertad'),
('Luis Gómez', 'luis.gomez@email.com', '$2y$10$akA4k9PxDVk88HSND2VkheBdqi5XMWdlRFLZww3qYG79uzPD3/OH2',
 '05612378-4', '7011-4456', 'Urbanización Molineros, Lourdes, Colón');

-- Categorías de catálogo
INSERT INTO Categoria (nombre, descripcion) VALUES
('Lubricantes y filtros', 'Aceites, filtros de aceite y aire para motocicletas'),
('Frenos', 'Pastillas, discos, líquido de frenos y mangueras'),
('Motor y transmisión', 'Embragues, cadenas, piñones y kit de arrastre'),
('Neumáticos', 'Llantas y neumáticos para moto urban y doble propósito'),
('Eléctrico', 'Bujías, baterías, fusibles y bombillos'),
('Protección y accesorios', 'Cascos, guantes, intercomunicadores y maletas');

-- Productos (stock = inventario actual tras las ventas demo siguientes)
INSERT INTO Producto (nombre, descripcion, precio, stock, imagen, id_categoria) VALUES
('Aceite 4T 20W-50 946 ml', 'Mineral para motor 4 tiempos, uso urbano', 8.50, 48, 'default.jpg', 1),
('Filtro de aceite Honda CG125/CG150', 'Filtro papel compatible serie CG', 6.25, 29, 'default.jpg', 1),
('Pastillas de freno delanteras Suzuki GN125', 'Cerámica, par delantero', 28.00, 15, 'default.jpg', 2),
('Kit embrague completo CG150', 'Discos, contrapeso y muelles estándar', 45.00, 10, 'default.jpg', 3),
('Neumático 90/90-18 6PR reforzado', 'Tubeless ready, uso caliente/pavimento', 62.00, 14, 'default.jpg', 4),
('Bujía NGK CR7HSA', 'Resistiva, motos 110–125 cc', 4.50, 59, 'default.jpg', 5),
('Batería moto 12V 5Ah', 'Sellada, bornes invertidos estándar', 38.00, 12, 'default.jpg', 5),
('Casco integral certificado ECE 22.06 talla M', 'Visor antirrayas, peso liviano', 95.00, 8, 'default.jpg', 6);

-- Pedido #1: compra en línea ya aprobada (entrega a domicilio)
INSERT INTO Pedido (
    fecha_pedido, total, direccionEnvio, id_usuario,
    estado_pedido, tipo_venta, cliente_tipo
) VALUES (
    '2026-05-08 10:15:00', 23.25,
    'Dir: Calle Arce 145 | Ref: Portón negro | Mun: San Salvador | Dep: San Salvador | Tel: 7856-2143',
    1, 'Aprobado', 'domicilio', 'registrado'
);

INSERT INTO DetallePedido (cantidad, precioUnitario, subtotal, id_pedido, id_producto) VALUES
(2, 8.50, 17.00, 1, 1),
(1, 6.25, 6.25, 1, 2);

INSERT INTO Pago (monto, metodo_pago, estado_pago, id_pedido) VALUES
(23.25, 'Transferencia', 'Aprobado', 1);

-- Pedido #2: pendiente de confirmación (transferencia reportada por el cliente)
INSERT INTO Pedido (
    fecha_pedido, total, direccionEnvio, id_usuario,
    estado_pedido, tipo_venta, cliente_tipo
) VALUES (
    '2026-05-12 16:40:00', 66.50,
    'Dir: Av. La Capilla 88 | Ref: Gasolinera UNO | Mun: Santa Tecla | Dep: La Libertad | Tel: 6122-8890',
    2, 'Pendiente', 'domicilio', 'registrado'
);

INSERT INTO DetallePedido (cantidad, precioUnitario, subtotal, id_pedido, id_producto) VALUES
(1, 62.00, 62.00, 2, 5),
(1, 4.50, 4.50, 2, 6);

INSERT INTO Pago (monto, metodo_pago, estado_pago, id_pedido) VALUES
(66.50, 'Transferencia', 'Pendiente', 2);

-- Carrito activo de un cliente (ensayo de compra, sin checkout aún)
INSERT INTO Carrito (fecha_creacion, total, id_usuario) VALUES
(NOW(), 45.00, 3);

INSERT INTO Item_carro (cantidad, subtotal, id_carrito, id_producto) VALUES
(1, 45.00, 1, 4);
