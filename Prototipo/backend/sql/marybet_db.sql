-- =========================================================================
-- BASE DE DATOS HÍBRIDA (RELACIONAL + JSON): CONFECCIONES MARYBET
-- Entorno Local On-Premise (XAMPP - MySQL / MariaDB)
-- =========================================================================

DROP DATABASE IF EXISTS marybet_db;
CREATE DATABASE marybet_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE marybet_db;

-- 1. TABLA DE USUARIOS (Administradores, Operarios y Clientes registrados)
CREATE TABLE usuarios (
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    correo VARCHAR(120) NOT NULL UNIQUE,
    telefono VARCHAR(25) DEFAULT NULL,
    password_hash VARCHAR(255) NOT NULL,
    rol ENUM('admin', 'operario', 'cliente') NOT NULL DEFAULT 'cliente',
    activo TINYINT(1) NOT NULL DEFAULT 1,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. TABLA DE REGISTRO DE AUDITORÍA (Trazabilidad de seguridad)
CREATE TABLE registro_auditoria (
    id_auditoria INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT DEFAULT NULL,
    accion VARCHAR(100) NOT NULL,
    modulo VARCHAR(50) NOT NULL,
    detalle TEXT,
    ip_origen VARCHAR(45) DEFAULT '127.0.0.1',
    fecha_evento TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 3. TABLA DE CLIENTES Y ENCARGOS PARTICULARES (Mostrador e Instituciones)
CREATE TABLE clientes (
    id_cliente INT AUTO_INCREMENT PRIMARY KEY,
    codigo_ficha VARCHAR(20) NOT NULL UNIQUE,
    nombre VARCHAR(80) NOT NULL,
    apellido VARCHAR(80) NOT NULL,
    telefono VARCHAR(25) NOT NULL,
    correo VARCHAR(120) DEFAULT NULL,
    perfil ENUM('Particular', 'Salud / Clínico', 'Escolar Individual', 'Institución / Colegio') DEFAULT 'Particular',
    tipo_trabajo VARCHAR(80) DEFAULT NULL,
    insumo_asociado VARCHAR(100) DEFAULT NULL,
    descripcion_trabajo TEXT,
    medidas_json JSON DEFAULT NULL, -- Guarda {talla, pecho, cintura, largo}
    fecha_entrega DATE DEFAULT NULL,
    valor_total INT DEFAULT 0,
    abono_pagado INT DEFAULT 0,
    estado_trabajo ENUM('Pendiente', 'En Costura', 'Listo para Entrega', 'Entregado') DEFAULT 'Pendiente',
    fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 4. TABLA DE INSUMOS (Telas en Metros e Hilos en Unidades)
CREATE TABLE insumos (
    id_insumo INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(20) NOT NULL UNIQUE,
    clase ENUM('tela', 'hilo') NOT NULL DEFAULT 'tela',
    nombre VARCHAR(120) NOT NULL,
    tipo_categoria VARCHAR(80) NOT NULL,
    color VARCHAR(60) NOT NULL,
    hex_color VARCHAR(10) NOT NULL DEFAULT '#1b2a4a',
    cantidad_actual DECIMAL(10,2) NOT NULL DEFAULT 0,
    stock_minimo DECIMAL(10,2) NOT NULL DEFAULT 15,
    proveedor VARCHAR(120) DEFAULT 'Distribuidora Mayorista (Santiago)',
    rendimiento_estimado VARCHAR(80) DEFAULT NULL,
    descripcion TEXT,
    sirve_para_json JSON DEFAULT NULL, -- Lista de usos recomendados
    ultimo_movimiento VARCHAR(255) DEFAULT 'Stock inicial registrado',
    fecha_actualizacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 5. TABLA DE MOVIMIENTOS DE INVENTARIO (Kardex de entradas, salidas y mermas)
CREATE TABLE movimientos_inventario (
    id_movimiento INT AUTO_INCREMENT PRIMARY KEY,
    id_insumo INT NOT NULL,
    id_usuario INT DEFAULT NULL,
    tipo_movimiento ENUM('entrada', 'salida_orden', 'ajuste_manual', 'merma') NOT NULL,
    cantidad_delta DECIMAL(10,2) NOT NULL,
    stock_resultante DECIMAL(10,2) NOT NULL,
    motivo VARCHAR(255) NOT NULL,
    fecha_movimiento TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_insumo) REFERENCES insumos(id_insumo) ON DELETE CASCADE,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 6. TABLA DE PRENDAS BASE (Catálogo base para cotizaciones y recetas)
CREATE TABLE prendas_base (
    id_prenda INT AUTO_INCREMENT PRIMARY KEY,
    nombre_modelo VARCHAR(100) NOT NULL,
    categoria ENUM('poleron', 'delantal') NOT NULL DEFAULT 'poleron',
    precio_base INT NOT NULL DEFAULT 25000,
    consumo_tela_metros DECIMAL(5,2) NOT NULL DEFAULT 1.50
) ENGINE=InnoDB;

-- 7. TABLA DE RECETA POR PRENDA (Vincula qué insumo consume cada prenda base)
CREATE TABLE recetas_prenda (
    id_receta INT AUTO_INCREMENT PRIMARY KEY,
    id_prenda INT NOT NULL,
    id_insumo INT NOT NULL,
    cantidad_requerida DECIMAL(6,2) NOT NULL,
    FOREIGN KEY (id_prenda) REFERENCES prendas_base(id_prenda) ON DELETE CASCADE,
    FOREIGN KEY (id_insumo) REFERENCES insumos(id_insumo) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 8. TABLA DE DISEÑOS DEL PREVISUALIZADOR 2D (Almacenamiento Híbrido JSON)
CREATE TABLE disenos_previsualizacion (
    id_diseno INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT DEFAULT NULL,
    modelo_base VARCHAR(60) NOT NULL,
    tela_seleccionada VARCHAR(80) NOT NULL,
    configuracion_json JSON NOT NULL, -- Guarda colores por pieza, cortes, textos, fuentes y coordenadas
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 9. TABLA CENTRAL: ÓRDENES DE CONFECCIÓN
CREATE TABLE ordenes_confeccion (
    id_orden INT AUTO_INCREMENT PRIMARY KEY,
    codigo_orden VARCHAR(25) NOT NULL UNIQUE,
    id_cliente INT DEFAULT NULL,
    id_usuario INT DEFAULT NULL,
    id_diseno INT DEFAULT NULL,
    nombre_cliente_institucion VARCHAR(150) NOT NULL,
    telefono_contacto VARCHAR(25) NOT NULL,
    descripcion_prenda VARCHAR(255) NOT NULL,
    cantidad_prendas INT NOT NULL DEFAULT 1,
    aplica_tarifa_volumen TINYINT(1) NOT NULL DEFAULT 0,
    monto_total INT NOT NULL DEFAULT 0,
    anticipo_pagado INT NOT NULL DEFAULT 0,
    medio_pago ENUM('Transferencia', 'Efectivo', 'Terminal POS') DEFAULT 'Transferencia',
    estado_orden ENUM('Pendiente', 'En Corte', 'Confección', 'Terminaciones', 'Terminada') DEFAULT 'Pendiente',
    fecha_orden TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_cliente) REFERENCES clientes(id_cliente) ON DELETE SET NULL,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE SET NULL,
    FOREIGN KEY (id_diseno) REFERENCES disenos_previsualizacion(id_diseno) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 10. TABLA DETALLE DE ORDEN
CREATE TABLE detalles_orden (
    id_detalle INT AUTO_INCREMENT PRIMARY KEY,
    id_orden INT NOT NULL,
    id_prenda INT DEFAULT NULL,
    talla VARCHAR(15) DEFAULT 'Estándar',
    cantidad INT NOT NULL DEFAULT 1,
    precio_unitario INT NOT NULL DEFAULT 0,
    FOREIGN KEY (id_orden) REFERENCES ordenes_confeccion(id_orden) ON DELETE CASCADE,
    FOREIGN KEY (id_prenda) REFERENCES prendas_base(id_prenda) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 11. TABLA DE TRANSACCIONES DE PAGO (Anticipos y saldos)
CREATE TABLE transacciones_pago (
    id_pago INT AUTO_INCREMENT PRIMARY KEY,
    id_orden INT NOT NULL,
    monto INT NOT NULL,
    tipo_pago ENUM('Anticipo', 'Saldo Final', 'Pago Completo') NOT NULL DEFAULT 'Anticipo',
    medio_pago ENUM('Transferencia', 'Efectivo', 'Terminal POS') NOT NULL DEFAULT 'Transferencia',
    fecha_pago TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_orden) REFERENCES ordenes_confeccion(id_orden) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =========================================================================
-- DATOS SEMILLA INICIALES (SEED DATA) PARA PRUEBAS INMEDIATAS
-- (La contraseña por defecto de estos usuarios es: 123456)
-- =========================================================================

INSERT INTO usuarios (nombre, correo, telefono, password_hash, rol) VALUES
('María Subicueta', 'maria@marybet.cl', '56999999999', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin'),
('Humberto Lagos', 'humberto@marybet.cl', '56988888888', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin'),
('Cliente Prueba', 'cliente@gmail.com', '56977777777', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'cliente');

INSERT INTO insumos (codigo, clase, nombre, tipo_categoria, color, hex_color, cantidad_actual, stock_minimo, proveedor, rendimiento_estimado, descripcion, sirve_para_json, ultimo_movimiento) VALUES
('TEL-001', 'tela', 'Franela Algodón Cardado', 'Algodón / Franela', 'Azul Marino', '#1b2a4a', 68, 20, 'Textil Independencia (Santiago)', '1.6m por Chaqueta', 'Tela de punto grueso con interior afelpado suave. No destiñe ni genera motas.', '["Chaquetas Generacionales 3° y 4° Medio", "Polerones Canguro y Americanos", "Buzos Escolares"]', 'Ingreso de 2 rollos traídos desde Santiago.'),
('HIL-001', 'hilo', 'Hilo Bordado Poliéster Brillante', 'Hilo de Bordado', 'Amarillo Crema', '#FBE292', 18, 6, 'Hilos Cadena / Independencia (Stgo)', '~45 bordados por hilo', 'Hilo de alta resistencia a la tracción y brillo permanente para máquinas bordadoras.', '["Bordado de nombres en espalda", "Insignias doradas de colegios", "Letras en pecho"]', 'Uso en taller: Bordado generación 4° Medio A (-2 hilos).'),
('TEL-002', 'tela', 'Franela Algodón Cardado', 'Algodón / Franela', 'Blanco', '#f5f5f5', 12, 20, 'Textil Independencia (Santiago)', '0.7m por par de mangas', 'Franela de alto gramaje utilizada para mangas combinadas y cortes de polerones universitarios.', '["Mangas de Polerón Americano", "Cortes en V y Franjas de Pecho", "Capuchas Bicolor"]', 'Descuento automático: Orden Liceo La Calera (-18m).'),
('HIL-002', 'hilo', 'Hilo Costura Industrial 40/2', 'Hilo Costura / Overlock', 'Azul Marino', '#1b2a4a', 4, 6, 'Distribuidora Patronato (Santiago)', 'Unión de ~30 prendas por hilo', 'Hilo de poliéster hilado de alta tenacidad para costura recta y overlock.', '["Costura estructural de polerones azul marino", "Unión de cierres y bolsillos", "Bastas escolares"]', 'Alerta: Quedan pocos hilos azul marino en máquinas.'),
('TEL-003', 'tela', 'Tela Antifluido Elasticada', 'Clínica / Antifluido', 'Celeste Clínico', '#2c7da0', 45, 15, 'Importadora Textil Bellavista (Stgo)', '1.8m por Uniforme Clínico', 'Tejido repelente a líquidos y salpicaduras con caída ligera y secado rápido.', '["Casacas Clínicas Cuello V", "Pantalones Clínicos", "Uniformes de Enfermería"]', 'Stock verificado sin diferencias.'),
('TEL-004', 'tela', 'Gabardina Clínica Premium', 'Clínica / Antifluido', 'Blanco', '#ffffff', 9, 15, 'Importadora Textil Bellavista (Stgo)', '2.1m por Delantal Largo', 'Tela estructurada de alta resistencia al cloro y planchado frecuente.', '["Delantales Médicos Largos", "Delantales de Laboratorio", "Batas Clínicas"]', 'Retiro manual (-2m): Compostura cliente particular.');

INSERT INTO prendas_base (nombre_modelo, categoria, precio_base, consumo_tela_metros) VALUES
('Polerón Americano Generacional', 'poleron', 26000, 1.60),
('Polerón Canguro Bordado', 'poleron', 24000, 1.50),
('Chaqueta Zipper Institucional', 'poleron', 25000, 1.50),
('Delantal Clínico Antifluido', 'delantal', 19500, 1.80),
('Polerón Polo Piqué', 'poleron', 21000, 1.30);

INSERT INTO clientes (codigo_ficha, nombre, apellido, telefono, correo, perfil, tipo_trabajo, insumo_asociado, descripcion_trabajo, medidas_json, fecha_entrega, valor_total, abono_pagado, estado_trabajo) VALUES
('CLI-001', 'Rosa', 'González', '56987654321', 'rosa.gonzalez@gmail.com', 'Particular', 'Basta / Ruedo', 'Hilo Costura Azul Marino', 'Subir 4 cm de basta en 2 pantalones escolares azul marino.', '{"talla":"14","pecho":"-","cintura":"72","largo":"88"}', '2026-11-15', 6000, 3000, 'En Costura'),
('CLI-002', 'Claudio', 'Aravena', '56976543210', 'claudio.aravena@saludcalera.cl', 'Salud / Clínico', 'Confección a Medida', 'Tela Clínica / Gabardina', 'Confeccionar 2 casacas clínicas cuello V color celeste con bordado.', '{"talla":"L","pecho":"106","cintura":"96","largo":"74"}', '2026-11-16', 39000, 20000, 'Listo para Entrega');

INSERT INTO ordenes_confeccion (codigo_orden, nombre_cliente_institucion, telefono_contacto, descripcion_prenda, cantidad_prendas, aplica_tarifa_volumen, monto_total, anticipo_pagado, medio_pago, estado_orden) VALUES
('ORD-2026-01', '4° Medio A - Liceo San Nicolás (La Calera)', '56988776655', 'Polerón Americano (Azul Marino / Mangas Blancas + Nombres Espalda)', 32, 1, 731000, 400000, 'Transferencia', 'Confección'),
('ORD-2026-02', 'Centro Médico Las Cabritas', '56977665544', 'Delantal Clínico Antifluido (Celeste + Logo Bordado)', 14, 0, 273000, 150000, 'Transferencia', 'Terminada'),
('ORD-2026-03', '3° Medio B - Colegio Teresa Brown', '56966554433', 'Polerón Canguro (Negro / Corte en V Dorado)', 28, 1, 591000, 300000, 'Efectivo', 'En Corte');