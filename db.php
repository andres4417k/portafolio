<?php
/**
 * Configuración y conexión MySQL + alineación del esquema con el código actual.
 * Evita errores del panel cuando la BD fue creada con un TyTDB.sql antiguo.
 */

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '4321chino');
define('DB_NAME', 'TyTDB');
define('DB_PORT', 3306);

/**
 * @return mysqli
 */
function db_connect()
{
    static $conn = null;
    if ($conn instanceof mysqli) {
        return $conn;
    }
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    if ($conn->connect_error) {
        die('Error de conexión: ' . $conn->connect_error);
    }
    $conn->set_charset('utf8mb4');
    motorepuestos_ensure_schema($conn);
    return $conn;
}

/**
 * @param mysqli $conn
 * @param string $schema
 * @param string $table
 * @param string $column
 */
function db_column_exists($conn, $schema, $table, $column)
{
    $s = $conn->real_escape_string($schema);
    $t = $conn->real_escape_string($table);
    $c = $conn->real_escape_string($column);
    $r = $conn->query(
        "SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA='$s' AND TABLE_NAME='$t' AND COLUMN_NAME='$c' LIMIT 1"
    );
    return $r && $r->num_rows > 0;
}

/**
 * Elimina FKs de Pedido que apunten a Usuario(id_usuario) para poder usar NULL.
 *
 * @param mysqli $conn
 */
function db_drop_pedido_usuario_foreign_keys($conn)
{
    $db = $conn->real_escape_string(DB_NAME);
    $r  = $conn->query(
        "SELECT DISTINCT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA='$db' AND TABLE_NAME='Pedido'
           AND COLUMN_NAME='id_usuario' AND REFERENCED_TABLE_NAME='Usuario'"
    );
    if (!$r) {
        return;
    }
    while ($row = $r->fetch_assoc()) {
        $fk = $row['CONSTRAINT_NAME'];
        $fk = preg_replace('/[^A-Za-z0-9_]/', '', $fk);
        if ($fk === '') {
            continue;
        }
        $conn->query("ALTER TABLE Pedido DROP FOREIGN KEY `$fk`");
    }
}

/**
 * Restaura FK Pedido(id_usuario) -> Usuario si no existe (nombre fijo).
 *
 * @param mysqli $conn
 */
function db_ensure_pedido_usuario_foreign_key($conn)
{
    $db = $conn->real_escape_string(DB_NAME);
    $r  = $conn->query(
        "SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA='$db' AND TABLE_NAME='Pedido'
           AND CONSTRAINT_NAME='fk_motorep_pedido_usuario' LIMIT 1"
    );
    if ($r && $r->num_rows > 0) {
        return;
    }
    $conn->query(
        'ALTER TABLE Pedido ADD CONSTRAINT fk_motorep_pedido_usuario
         FOREIGN KEY (id_usuario) REFERENCES Usuario(id_usuario)
         ON DELETE SET NULL ON UPDATE CASCADE'
    );
}

/**
 * @param mysqli $conn
 */
function motorepuestos_ensure_schema($conn)
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    @ $conn->query('ALTER TABLE Administrador MODIFY COLUMN `contraseña` VARCHAR(255) NOT NULL');
    @ $conn->query('ALTER TABLE Usuario MODIFY COLUMN `contraseña` VARCHAR(255) NOT NULL');

    if (!db_column_exists($conn, DB_NAME, 'Usuario', 'dui')) {
        $conn->query('ALTER TABLE Usuario ADD COLUMN dui VARCHAR(20) NULL DEFAULT NULL AFTER correo');
    }

    $dbEsc = $conn->real_escape_string(DB_NAME);
    $rqNull = $conn->query(
        "SELECT IS_NULLABLE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA='$dbEsc' AND TABLE_NAME='Pedido' AND COLUMN_NAME='id_usuario' LIMIT 1"
    );
    $idUserNullable = ($rqNull && ($rowN = $rqNull->fetch_assoc()) && $rowN['IS_NULLABLE'] === 'YES');
    if (!$idUserNullable) {
        db_drop_pedido_usuario_foreign_keys($conn);
        @ $conn->query('ALTER TABLE Pedido MODIFY COLUMN id_usuario INT NULL');
    }

    $add = function ($table, $column, $definition) use ($conn) {
        if (!db_column_exists($conn, DB_NAME, $table, $column)) {
            $conn->query("ALTER TABLE `$table` ADD COLUMN $definition");
        }
    };

    $add('Pedido', 'estado_pedido', "estado_pedido VARCHAR(30) NOT NULL DEFAULT 'Pendiente'");
    $add('Pedido', 'tipo_venta', "tipo_venta VARCHAR(20) NOT NULL DEFAULT 'domicilio'");
    $add('Pedido', 'cliente_tipo', "cliente_tipo VARCHAR(20) NOT NULL DEFAULT 'registrado'");
    $add('Pedido', 'nombre_cliente', 'nombre_cliente VARCHAR(120) NULL DEFAULT NULL');
    $add('Pedido', 'dui_cliente', 'dui_cliente VARCHAR(20) NULL DEFAULT NULL');
    $add('Pedido', 'telefono_cliente', 'telefono_cliente VARCHAR(30) NULL DEFAULT NULL');
    $add('Pedido', 'correo_cliente', 'correo_cliente VARCHAR(120) NULL DEFAULT NULL');
    $add('Pedido', 'direccion_cliente', 'direccion_cliente VARCHAR(255) NULL DEFAULT NULL');

    @ $conn->query(
        'ALTER TABLE Pedido MODIFY COLUMN fecha_pedido DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP'
    );

    db_ensure_pedido_usuario_foreign_key($conn);

    @ $conn->query(
        'ALTER TABLE Carrito MODIFY COLUMN fecha_creacion DATETIME NULL DEFAULT CURRENT_TIMESTAMP'
    );
    @ $conn->query('ALTER TABLE Carrito MODIFY COLUMN total DECIMAL(10,2) NULL DEFAULT 0');

    @ $conn->query(
        'ALTER TABLE Pago MODIFY COLUMN fecha_pago DATETIME NULL DEFAULT CURRENT_TIMESTAMP'
    );
}
