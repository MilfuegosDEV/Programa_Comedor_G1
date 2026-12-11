-- =====================================================================
--  Programa Comedor G1 - Universidad Fidélitas (SC-502)
--  Base de datos para la gestión de comedores estudiantiles (PANEA)
--  Motor: MySQL 8 / MariaDB 10.4+ (XAMPP)
--
--  Uso: en phpMyAdmin -> Importar -> seleccionar este archivo.
--       o por consola: mysql -u root < database/schema.sql
--
--  ATENCIÓN: el script elimina y vuelve a crear la base `comedor_g1`.
--
--  CAMBIO respecto a la versión anterior (conexión PHP <-> MySQL):
--    * inventario.fecha_vencimiento (DATE NULL): la necesitan las alertas de
--      "por vencer" y el reporte de existencias. Al final del script se
--      cargan fechas de ejemplo relativas a HOY para que las alertas se vean.
-- =====================================================================

DROP DATABASE IF EXISTS comedor_g1;
CREATE DATABASE comedor_g1
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE comedor_g1;

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
--  1. Seguridad: roles y usuarios
-- ---------------------------------------------------------------------

CREATE TABLE roles (
  id_rol      INT          NOT NULL AUTO_INCREMENT,
  nombre      VARCHAR(50)  NOT NULL,
  descripcion VARCHAR(255) NULL,
  PRIMARY KEY (id_rol),
  UNIQUE KEY uq_roles_nombre (nombre)
) ENGINE=InnoDB;

CREATE TABLE centros_educativos (
  id_centro   INT          NOT NULL AUTO_INCREMENT,
  codigo      VARCHAR(20)  NOT NULL,           -- código presupuestario MEP
  nombre      VARCHAR(100) NOT NULL,
  regional    VARCHAR(100) NOT NULL,           -- Dirección Regional de Educación
  activo      BOOLEAN      NOT NULL DEFAULT TRUE,
  PRIMARY KEY (id_centro),
  UNIQUE KEY uq_centros_codigo (codigo)
) ENGINE=InnoDB;

CREATE TABLE usuarios (
  id_usuario      INT          NOT NULL AUTO_INCREMENT,
  id_rol          INT          NOT NULL,
  id_centro       INT          NULL,           -- NULL para supervisión (ve todos los centros)
  nombre          VARCHAR(100) NOT NULL,
  correo          VARCHAR(100) NOT NULL,
  contrasena_hash VARCHAR(255) NOT NULL,       -- generado con password_hash() en PHP
  activo          BOOLEAN      NOT NULL DEFAULT TRUE,
  creado_en       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ultimo_acceso   DATETIME     NULL,
  PRIMARY KEY (id_usuario),
  UNIQUE KEY uq_usuarios_correo (correo),
  KEY idx_usuarios_rol (id_rol),
  KEY idx_usuarios_centro (id_centro),
  CONSTRAINT fk_usuarios_rol    FOREIGN KEY (id_rol)    REFERENCES roles (id_rol),
  CONSTRAINT fk_usuarios_centro FOREIGN KEY (id_centro) REFERENCES centros_educativos (id_centro)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  2. Beneficiarios
-- ---------------------------------------------------------------------

CREATE TABLE beneficiarios (
  id_beneficiario      INT          NOT NULL AUTO_INCREMENT,
  id_centro            INT          NOT NULL,
  nombre               VARCHAR(100) NOT NULL,
  identificacion       VARCHAR(20)  NOT NULL,
  nivel                VARCHAR(50)  NOT NULL,  -- ej. "1° grado", "7° año"
  participa_vacaciones BOOLEAN      NOT NULL DEFAULT FALSE,
  activo               BOOLEAN      NOT NULL DEFAULT TRUE,
  PRIMARY KEY (id_beneficiario),
  UNIQUE KEY uq_beneficiarios_identificacion (identificacion),
  KEY idx_beneficiarios_centro (id_centro),
  CONSTRAINT fk_beneficiarios_centro FOREIGN KEY (id_centro) REFERENCES centros_educativos (id_centro)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  3. Catálogos: proveedores y productos
-- ---------------------------------------------------------------------

CREATE TABLE proveedores (
  id_proveedor INT          NOT NULL AUTO_INCREMENT,
  nombre       VARCHAR(100) NOT NULL,
  telefono     VARCHAR(20)  NULL,
  correo       VARCHAR(100) NULL,
  activo       BOOLEAN      NOT NULL DEFAULT TRUE,
  PRIMARY KEY (id_proveedor),
  UNIQUE KEY uq_proveedores_nombre (nombre)
) ENGINE=InnoDB;

CREATE TABLE productos (
  id_producto   INT           NOT NULL AUTO_INCREMENT,
  nombre        VARCHAR(100)  NOT NULL,
  unidad_medida VARCHAR(20)   NOT NULL,        -- kg, litro, unidad...
  stock_minimo  DECIMAL(10,2) NOT NULL DEFAULT 0,
  activo        BOOLEAN       NOT NULL DEFAULT TRUE,
  PRIMARY KEY (id_producto),
  UNIQUE KEY uq_productos_nombre (nombre),
  CONSTRAINT chk_productos_stock_min CHECK (stock_minimo >= 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  4. Menús: platillos, ingredientes y menú diario
-- ---------------------------------------------------------------------

CREATE TABLE platillos (
  id_platillo INT          NOT NULL AUTO_INCREMENT,
  nombre      VARCHAR(100) NOT NULL,
  descripcion VARCHAR(255) NULL,
  activo      BOOLEAN      NOT NULL DEFAULT TRUE,
  PRIMARY KEY (id_platillo),
  UNIQUE KEY uq_platillos_nombre (nombre)
) ENGINE=InnoDB;

-- Receta: cuánto de cada producto lleva UNA ración del platillo
CREATE TABLE platillo_ingredientes (
  id_platillo         INT           NOT NULL,
  id_producto         INT           NOT NULL,
  cantidad_por_racion DECIMAL(10,3) NOT NULL,
  PRIMARY KEY (id_platillo, id_producto),
  KEY idx_ping_producto (id_producto),
  CONSTRAINT fk_ping_platillo FOREIGN KEY (id_platillo) REFERENCES platillos (id_platillo) ON DELETE CASCADE,
  CONSTRAINT fk_ping_producto FOREIGN KEY (id_producto) REFERENCES productos (id_producto),
  CONSTRAINT chk_ping_cantidad CHECK (cantidad_por_racion > 0)
) ENGINE=InnoDB;

-- Menú de un centro para una fecha y tiempo de comida
CREATE TABLE menus (
  id_menu       INT      NOT NULL AUTO_INCREMENT,
  id_centro     INT      NOT NULL,
  fecha         DATE     NOT NULL,
  tiempo_comida ENUM('DESAYUNO','ALMUERZO','MERIENDA') NOT NULL DEFAULT 'ALMUERZO',
  id_usuario    INT      NOT NULL,             -- quién lo registró
  PRIMARY KEY (id_menu),
  UNIQUE KEY uq_menus_centro_fecha_tiempo (id_centro, fecha, tiempo_comida),
  KEY idx_menus_usuario (id_usuario),
  CONSTRAINT fk_menus_centro  FOREIGN KEY (id_centro)  REFERENCES centros_educativos (id_centro),
  CONSTRAINT fk_menus_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)
) ENGINE=InnoDB;

-- Corrección del diagrama: un menú puede tener varios platillos
CREATE TABLE menu_platillos (
  id_menu     INT NOT NULL,
  id_platillo INT NOT NULL,
  PRIMARY KEY (id_menu, id_platillo),
  KEY idx_mpl_platillo (id_platillo),
  CONSTRAINT fk_mpl_menu     FOREIGN KEY (id_menu)     REFERENCES menus (id_menu) ON DELETE CASCADE,
  CONSTRAINT fk_mpl_platillo FOREIGN KEY (id_platillo) REFERENCES platillos (id_platillo)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  5. Compras (con flujo de aprobación del director)
-- ---------------------------------------------------------------------

CREATE TABLE compras (
  id_compra        INT           NOT NULL AUTO_INCREMENT,
  id_centro        INT           NOT NULL,
  id_proveedor     INT           NOT NULL,
  id_usuario       INT           NOT NULL,     -- encargado que registra
  fecha            DATE          NOT NULL,
  numero_factura   VARCHAR(50)   NULL,
  estado           ENUM('PENDIENTE','APROBADA','RECHAZADA') NOT NULL DEFAULT 'PENDIENTE',
  id_aprobador     INT           NULL,         -- director que aprueba/rechaza
  fecha_aprobacion DATETIME      NULL,
  observaciones    VARCHAR(255)  NULL,
  PRIMARY KEY (id_compra),
  KEY idx_compras_centro_fecha (id_centro, fecha),
  KEY idx_compras_proveedor (id_proveedor),
  KEY idx_compras_usuario (id_usuario),
  KEY idx_compras_aprobador (id_aprobador),
  CONSTRAINT fk_compras_centro    FOREIGN KEY (id_centro)    REFERENCES centros_educativos (id_centro),
  CONSTRAINT fk_compras_proveedor FOREIGN KEY (id_proveedor) REFERENCES proveedores (id_proveedor),
  CONSTRAINT fk_compras_usuario   FOREIGN KEY (id_usuario)   REFERENCES usuarios (id_usuario),
  CONSTRAINT fk_compras_aprobador FOREIGN KEY (id_aprobador) REFERENCES usuarios (id_usuario)
) ENGINE=InnoDB;

CREATE TABLE detalle_compras (
  id_detalle      INT           NOT NULL AUTO_INCREMENT,
  id_compra       INT           NOT NULL,
  id_producto     INT           NOT NULL,
  cantidad        DECIMAL(10,2) NOT NULL,
  precio_unitario DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (id_detalle),
  UNIQUE KEY uq_detalle_compra_producto (id_compra, id_producto),
  KEY idx_detalle_producto (id_producto),
  CONSTRAINT fk_detalle_compra   FOREIGN KEY (id_compra)   REFERENCES compras (id_compra) ON DELETE CASCADE,
  CONSTRAINT fk_detalle_producto FOREIGN KEY (id_producto) REFERENCES productos (id_producto),
  CONSTRAINT chk_detalle_cantidad CHECK (cantidad > 0),
  CONSTRAINT chk_detalle_precio   CHECK (precio_unitario >= 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  6. Inventario y movimientos (entradas / salidas)
-- ---------------------------------------------------------------------

-- Existencia actual de cada producto en cada centro.
-- cantidad_actual se puede recalcular desde movimientos_inventario; se guarda
-- a propósito (desnormalización controlada) para consultar el stock y las
-- alertas sin sumar toda la bitácora en cada consulta.
CREATE TABLE inventario (
  id_inventario      INT           NOT NULL AUTO_INCREMENT,
  id_centro          INT           NOT NULL,
  id_producto        INT           NOT NULL,
  cantidad_actual    DECIMAL(10,2) NOT NULL DEFAULT 0,
  fecha_vencimiento  DATE          NULL,           -- vencimiento más próximo del producto (alertas)
  actualizado_en     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id_inventario),
  UNIQUE KEY uq_inventario_centro_producto (id_centro, id_producto),
  KEY idx_inventario_producto (id_producto),
  CONSTRAINT fk_inventario_centro   FOREIGN KEY (id_centro)   REFERENCES centros_educativos (id_centro),
  CONSTRAINT fk_inventario_producto FOREIGN KEY (id_producto) REFERENCES productos (id_producto),
  CONSTRAINT chk_inventario_cantidad CHECK (cantidad_actual >= 0)
) ENGINE=InnoDB;

-- Bitácora de cada entrada o salida (base para reportes de consumo y auditoría).
-- Regla: PHP inserta el movimiento y actualiza inventario.cantidad_actual
-- dentro de la misma transacción.
CREATE TABLE movimientos_inventario (
  id_movimiento INT           NOT NULL AUTO_INCREMENT,
  id_centro     INT           NOT NULL,
  id_producto   INT           NOT NULL,
  id_usuario    INT           NOT NULL,
  tipo          ENUM('ENTRADA','SALIDA') NOT NULL,
  origen        ENUM('COMPRA','RACION','DESPERDICIO','AJUSTE') NOT NULL,
  id_referencia INT           NULL,            -- id_compra / id_racion / id_desperdicio según origen
  cantidad      DECIMAL(10,2) NOT NULL,        -- siempre positiva; el signo lo da `tipo`
  fecha         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  observacion   VARCHAR(255)  NULL,
  PRIMARY KEY (id_movimiento),
  KEY idx_mov_centro_producto_fecha (id_centro, id_producto, fecha),
  KEY idx_mov_origen_ref (origen, id_referencia),
  KEY idx_mov_producto (id_producto),
  KEY idx_mov_usuario (id_usuario),
  CONSTRAINT fk_mov_centro   FOREIGN KEY (id_centro)   REFERENCES centros_educativos (id_centro),
  CONSTRAINT fk_mov_producto FOREIGN KEY (id_producto) REFERENCES productos (id_producto),
  CONSTRAINT fk_mov_usuario  FOREIGN KEY (id_usuario)  REFERENCES usuarios (id_usuario),
  CONSTRAINT chk_mov_cantidad CHECK (cantidad > 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  7. Raciones servidas y desperdicio
-- ---------------------------------------------------------------------

-- El centro y la fecha se obtienen del menú (id_menu), así se evita
-- una dependencia transitiva (3FN).
CREATE TABLE raciones_servidas (
  id_racion         INT      NOT NULL AUTO_INCREMENT,
  id_menu           INT      NOT NULL,
  id_usuario        INT      NOT NULL,
  cantidad_raciones INT      NOT NULL,
  registrado_en     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_racion),
  UNIQUE KEY uq_raciones_menu (id_menu),       -- un registro de raciones por menú
  KEY idx_raciones_usuario (id_usuario),
  CONSTRAINT fk_raciones_menu    FOREIGN KEY (id_menu)    REFERENCES menus (id_menu),
  CONSTRAINT fk_raciones_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario),
  CONSTRAINT chk_raciones_cantidad CHECK (cantidad_raciones >= 0)
) ENGINE=InnoDB;

CREATE TABLE desperdicios (
  id_desperdicio INT           NOT NULL AUTO_INCREMENT,
  id_centro      INT           NOT NULL,
  id_producto    INT           NOT NULL,
  id_usuario     INT           NOT NULL,
  fecha          DATE          NOT NULL,
  cantidad       DECIMAL(10,2) NOT NULL,
  motivo         ENUM('VENCIMIENTO','DETERIORO','SOBRANTE','OTRO') NOT NULL DEFAULT 'OTRO',
  detalle        VARCHAR(255)  NULL,
  PRIMARY KEY (id_desperdicio),
  KEY idx_desp_centro_fecha (id_centro, fecha),
  KEY idx_desp_producto (id_producto),
  KEY idx_desp_usuario (id_usuario),
  CONSTRAINT fk_desp_centro   FOREIGN KEY (id_centro)   REFERENCES centros_educativos (id_centro),
  CONSTRAINT fk_desp_producto FOREIGN KEY (id_producto) REFERENCES productos (id_producto),
  CONSTRAINT fk_desp_usuario  FOREIGN KEY (id_usuario)  REFERENCES usuarios (id_usuario),
  CONSTRAINT chk_desp_cantidad CHECK (cantidad > 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
--  8. Vistas para el módulo de reportes
-- ---------------------------------------------------------------------

-- Productos en o por debajo del stock mínimo (alertas de inventario)
CREATE VIEW v_alertas_stock AS
SELECT c.id_centro,
       c.nombre            AS centro,
       p.id_producto,
       p.nombre            AS producto,
       p.unidad_medida,
       i.cantidad_actual,
       p.stock_minimo
FROM inventario i
JOIN productos p          ON p.id_producto = i.id_producto
JOIN centros_educativos c ON c.id_centro   = i.id_centro
WHERE i.cantidad_actual <= p.stock_minimo;

-- Existencias actuales por centro
CREATE VIEW v_existencias AS
SELECT c.id_centro,
       c.nombre            AS centro,
       p.id_producto,
       p.nombre            AS producto,
       p.unidad_medida,
       i.cantidad_actual,
       p.stock_minimo,
       (i.cantidad_actual <= p.stock_minimo) AS bajo_minimo
FROM inventario i
JOIN productos p          ON p.id_producto = i.id_producto
JOIN centros_educativos c ON c.id_centro   = i.id_centro;

-- Consumo (salidas por raciones) por centro, producto y fecha
CREATE VIEW v_consumo_diario AS
SELECT m.id_centro,
       DATE(m.fecha)       AS fecha,
       m.id_producto,
       p.nombre            AS producto,
       p.unidad_medida,
       SUM(m.cantidad)     AS cantidad_consumida
FROM movimientos_inventario m
JOIN productos p ON p.id_producto = m.id_producto
WHERE m.tipo = 'SALIDA' AND m.origen = 'RACION'
GROUP BY m.id_centro, DATE(m.fecha), m.id_producto, p.nombre, p.unidad_medida;

-- Desperdicio valorizado con el precio promedio de compras aprobadas
CREATE VIEW v_desperdicio AS
SELECT d.id_centro,
       c.nombre            AS centro,
       d.fecha,
       p.nombre            AS producto,
       p.unidad_medida,
       d.cantidad,
       d.motivo,
       ROUND(d.cantidad * COALESCE(pp.precio_promedio, 0), 2) AS costo_estimado
FROM desperdicios d
JOIN productos p          ON p.id_producto = d.id_producto
JOIN centros_educativos c ON c.id_centro   = d.id_centro
LEFT JOIN (
  SELECT dc.id_producto, AVG(dc.precio_unitario) AS precio_promedio
  FROM detalle_compras dc
  JOIN compras co ON co.id_compra = dc.id_compra AND co.estado = 'APROBADA'
  GROUP BY dc.id_producto
) pp ON pp.id_producto = d.id_producto;

-- Total de cada compra (no se guarda en la tabla para no duplicar datos)
CREATE VIEW v_compras_totales AS
SELECT co.id_compra,
       co.id_centro,
       co.fecha,
       co.estado,
       pr.nombre                                  AS proveedor,
       CAST(SUM(dc.cantidad * dc.precio_unitario) AS DECIMAL(12,2)) AS total
FROM compras co
JOIN proveedores pr     ON pr.id_proveedor = co.id_proveedor
JOIN detalle_compras dc ON dc.id_compra    = co.id_compra
GROUP BY co.id_compra, co.id_centro, co.fecha, co.estado, pr.nombre;

-- Raciones servidas con su centro y fecha (tomados del menú)
CREATE VIEW v_raciones AS
SELECT r.id_racion,
       m.id_centro,
       m.fecha,
       m.tiempo_comida,
       r.cantidad_raciones
FROM raciones_servidas r
JOIN menus m ON m.id_menu = r.id_menu;

-- Gasto mensual en compras aprobadas por centro
CREATE VIEW v_compras_mensuales AS
SELECT t.id_centro,
       c.nombre                       AS centro,
       DATE_FORMAT(t.fecha, '%Y-%m')  AS mes,
       COUNT(*)                       AS cantidad_compras,
       CAST(SUM(t.total) AS DECIMAL(12,2)) AS total_gastado
FROM v_compras_totales t
JOIN centros_educativos c ON c.id_centro = t.id_centro
WHERE t.estado = 'APROBADA'
GROUP BY t.id_centro, c.nombre, DATE_FORMAT(t.fecha, '%Y-%m');


-- =====================================================================
--  DATOS DE PRUEBA
--  Contraseña de todos los usuarios de prueba: Comedor2026!
-- =====================================================================

INSERT INTO roles (id_rol, nombre, descripcion) VALUES
  (1, 'ENCARGADO',  'Registra la operación diaria del comedor de su centro'),
  (2, 'DIRECTOR',   'Consulta y aprueba la información de su centro educativo'),
  (3, 'SUPERVISOR', 'Consulta y reportes de todos los centros');

INSERT INTO centros_educativos (id_centro, codigo, nombre, regional) VALUES
  (1, '0101', 'Escuela República de Chile',  'San José Central'),
  (2, '0745', 'Liceo de Moravia',            'San José Norte'),
  (3, '2210', 'Escuela Barrio San José',     'Alajuela');

-- Hash bcrypt de "Comedor2026!" generado con password_hash() de PHP
INSERT INTO usuarios (id_usuario, id_rol, id_centro, nombre, correo, contrasena_hash) VALUES
  (1, 1, 1,    'Ana Mora Solís',       'encargado1@comedor.test',  '$2y$10$aLBGQLnq/kDWDt3kZW2yhOOVctRYrtY/e2d3fgEs5ggxHQ9GNBu.C'),
  (2, 2, 1,    'Carlos Vargas Rojas',  'director1@comedor.test',   '$2y$10$aLBGQLnq/kDWDt3kZW2yhOOVctRYrtY/e2d3fgEs5ggxHQ9GNBu.C'),
  (3, 1, 2,    'Lucía Jiménez Arias',  'encargado2@comedor.test',  '$2y$10$aLBGQLnq/kDWDt3kZW2yhOOVctRYrtY/e2d3fgEs5ggxHQ9GNBu.C'),
  (4, 2, 2,    'Jorge Castro Mena',    'director2@comedor.test',   '$2y$10$aLBGQLnq/kDWDt3kZW2yhOOVctRYrtY/e2d3fgEs5ggxHQ9GNBu.C'),
  (5, 3, NULL, 'María Quesada Ulate',  'supervisor@comedor.test',  '$2y$10$aLBGQLnq/kDWDt3kZW2yhOOVctRYrtY/e2d3fgEs5ggxHQ9GNBu.C');

INSERT INTO beneficiarios (id_centro, nombre, identificacion, nivel, participa_vacaciones) VALUES
  (1, 'Sofía Hernández Calvo',   '1-2345-0001', '1° grado', TRUE),
  (1, 'Mateo Rodríguez Pérez',   '1-2345-0002', '3° grado', FALSE),
  (1, 'Valeria Chaves Brenes',   '1-2345-0003', '5° grado', TRUE),
  (1, 'Daniel Alfaro Soto',      '1-2345-0004', '6° grado', FALSE),
  (2, 'Isabella Méndez Vega',    '1-2345-0005', '7° año',   TRUE),
  (2, 'Sebastián Ramírez Núñez', '1-2345-0006', '9° año',   FALSE),
  (2, 'Camila Araya Fallas',     '1-2345-0007', '10° año',  TRUE),
  (3, 'Tomás Villalobos Leiva',  '2-3456-0008', '2° grado', TRUE);

INSERT INTO proveedores (id_proveedor, nombre, telefono, correo) VALUES
  (1, 'Consejo Nacional de Producción (CNP)', '2257-9355', 'ventas@cnp.test'),
  (2, 'Feria del Agricultor Zapote',           '2222-1111', NULL),
  (3, 'Distribuidora Lácteos del Valle',       '2440-2020', 'pedidos@lacteos.test');

INSERT INTO productos (id_producto, nombre, unidad_medida, stock_minimo) VALUES
  (1, 'Arroz',          'kg',     20.00),
  (2, 'Frijoles negros','kg',     15.00),
  (3, 'Pollo',          'kg',     10.00),
  (4, 'Huevos',         'unidad', 60.00),
  (5, 'Leche',          'litro',  20.00),
  (6, 'Plátano maduro', 'kg',      8.00),
  (7, 'Papa',           'kg',     10.00),
  (8, 'Aceite',         'litro',   5.00),
  (9, 'Tortillas',      'unidad', 50.00);

INSERT INTO platillos (id_platillo, nombre, descripcion) VALUES
  (1, 'Arroz con pollo',       'Arroz con pollo desmenuzado y vegetales'),
  (2, 'Casado',                'Arroz, frijoles, plátano maduro y huevo'),
  (3, 'Gallo pinto con huevo', 'Desayuno: gallo pinto, huevo y tortilla'),
  (4, 'Vaso de leche',         'Leche entera 250 ml');

INSERT INTO platillo_ingredientes (id_platillo, id_producto, cantidad_por_racion) VALUES
  (1, 1, 0.080), (1, 3, 0.070), (1, 8, 0.005),
  (2, 1, 0.080), (2, 2, 0.060), (2, 6, 0.050), (2, 4, 1.000), (2, 8, 0.005),
  (3, 1, 0.050), (3, 2, 0.040), (3, 4, 1.000), (3, 9, 1.000), (3, 8, 0.003),
  (4, 5, 0.250);

INSERT INTO menus (id_menu, id_centro, fecha, tiempo_comida, id_usuario) VALUES
  (1, 1, '2026-11-02', 'DESAYUNO', 1),
  (2, 1, '2026-11-02', 'ALMUERZO', 1),
  (3, 1, '2026-11-03', 'ALMUERZO', 1),
  (4, 2, '2026-11-02', 'ALMUERZO', 3),
  (5, 2, '2026-11-03', 'ALMUERZO', 3);

INSERT INTO menu_platillos (id_menu, id_platillo) VALUES
  (1, 3), (1, 4),
  (2, 1),
  (3, 2),
  (4, 2),
  (5, 1), (5, 4);

-- Compras: 3 aprobadas, 1 pendiente (para probar el flujo del director)
INSERT INTO compras (id_compra, id_centro, id_proveedor, id_usuario, fecha, numero_factura, estado, id_aprobador, fecha_aprobacion) VALUES
  (1, 1, 1, 1, '2026-10-30', 'CNP-10045', 'APROBADA',  2, '2026-10-30 15:00:00'),
  (2, 1, 3, 1, '2026-10-30', 'LV-882',    'APROBADA',  2, '2026-10-30 15:05:00'),
  (3, 2, 1, 3, '2026-10-31', 'CNP-10061', 'APROBADA',  4, '2026-10-31 10:30:00'),
  (4, 1, 2, 1, '2026-11-04', NULL,        'PENDIENTE', NULL, NULL);

INSERT INTO detalle_compras (id_compra, id_producto, cantidad, precio_unitario) VALUES
  (1, 1, 50.00,  950.00), (1, 2, 30.00, 1450.00), (1, 3, 25.00, 2800.00),
  (1, 4, 300.00,  110.00), (1, 6, 15.00,  700.00), (1, 8, 10.00, 1900.00),
  (1, 9, 150.00,  60.00),
  (2, 5, 40.00,  780.00),
  (3, 1, 40.00,  950.00), (3, 2, 25.00, 1450.00), (3, 3, 20.00, 2800.00),
  (3, 4, 150.00,  110.00), (3, 5, 30.00,  800.00), (3, 6, 15.00,  700.00),
  (3, 8, 8.00,  1900.00),
  (4, 6, 12.00,  650.00), (4, 7, 15.00,  600.00);

-- Raciones servidas
INSERT INTO raciones_servidas (id_racion, id_menu, id_usuario, cantidad_raciones) VALUES
  (1, 1, 1, 120),
  (2, 2, 1, 150),
  (3, 3, 1, 145),
  (4, 4, 3, 110),
  (5, 5, 3, 105);

-- Desperdicio registrado
INSERT INTO desperdicios (id_desperdicio, id_centro, id_producto, id_usuario, fecha, cantidad, motivo, detalle) VALUES
  (1, 1, 5, 1, '2026-11-03', 3.00, 'VENCIMIENTO', 'Leche vencida en refrigeradora'),
  (2, 1, 1, 1, '2026-11-03', 1.50, 'SOBRANTE',    'Arroz preparado no consumido'),
  (3, 2, 6, 3, '2026-11-02', 2.00, 'DETERIORO',   'Plátano sobremaduro');

-- ---------------------------------------------------------------------
--  Movimientos de inventario derivados de los datos anteriores
--  (en la aplicación esto lo hace PHP; aquí se genera con SQL)
-- ---------------------------------------------------------------------

-- Entradas por compras APROBADAS
INSERT INTO movimientos_inventario (id_centro, id_producto, id_usuario, tipo, origen, id_referencia, cantidad, fecha)
SELECT co.id_centro, dc.id_producto, co.id_usuario, 'ENTRADA', 'COMPRA', co.id_compra, dc.cantidad, co.fecha_aprobacion
FROM compras co
JOIN detalle_compras dc ON dc.id_compra = co.id_compra
WHERE co.estado = 'APROBADA';

-- Salidas por raciones: raciones * cantidad_por_racion de cada ingrediente
INSERT INTO movimientos_inventario (id_centro, id_producto, id_usuario, tipo, origen, id_referencia, cantidad, fecha)
SELECT m.id_centro, pi.id_producto, r.id_usuario, 'SALIDA', 'RACION', r.id_racion,
       ROUND(r.cantidad_raciones * pi.cantidad_por_racion, 2),
       TIMESTAMP(m.fecha, '13:00:00')
FROM raciones_servidas r
JOIN menus m                  ON m.id_menu = r.id_menu
JOIN menu_platillos mp        ON mp.id_menu = r.id_menu
JOIN platillo_ingredientes pi ON pi.id_platillo = mp.id_platillo;

-- Salidas por desperdicio
INSERT INTO movimientos_inventario (id_centro, id_producto, id_usuario, tipo, origen, id_referencia, cantidad, fecha, observacion)
SELECT d.id_centro, d.id_producto, d.id_usuario, 'SALIDA', 'DESPERDICIO', d.id_desperdicio, d.cantidad,
       TIMESTAMP(d.fecha, '16:00:00'), d.detalle
FROM desperdicios d;

-- Existencias = entradas - salidas (para todos los productos de cada centro con movimientos)
INSERT INTO inventario (id_centro, id_producto, cantidad_actual)
SELECT id_centro, id_producto,
       SUM(CASE WHEN tipo = 'ENTRADA' THEN cantidad ELSE -cantidad END)
FROM movimientos_inventario
GROUP BY id_centro, id_producto;

-- Fechas de vencimiento de ejemplo, relativas a HOY, para ver las alertas:
-- Pollo y Leche por vencer, Plátano vencido, el resto con fecha lejana.
UPDATE inventario
SET fecha_vencimiento = DATE_ADD(CURDATE(), INTERVAL CASE id_producto
      WHEN 1 THEN 200   -- Arroz
      WHEN 2 THEN 150   -- Frijoles negros
      WHEN 3 THEN 5     -- Pollo (por vencer)
      WHEN 4 THEN 20    -- Huevos
      WHEN 5 THEN 3     -- Leche (por vencer)
      WHEN 6 THEN -1    -- Plátano maduro (vencido)
      WHEN 7 THEN 60    -- Papa
      WHEN 8 THEN 120   -- Aceite
      WHEN 9 THEN 10    -- Tortillas
    END DAY);
