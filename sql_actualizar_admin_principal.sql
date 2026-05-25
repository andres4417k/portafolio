-- Ejecutar solo si ya tienes TyTDB poblada y quieres alinear el admin principal
-- sin reimportar todo TyTDB.sql (tras aplicar db.php al menos una vez).
USE TyTDB;

UPDATE Administrador
SET nombre = 'Carlos Méndez',
    correo = 'admin@gmail.com',
    contraseña = '$2y$10$Qb696ktTNM2bqRMfQQc6BuxZGlT4ABkdySrqMtGxpx2pZ5p6hpT66'
ORDER BY id_admin ASC
LIMIT 1;

-- Contraseña anterior/nueva unificada: 123456 (hash bcrypt arriba)
