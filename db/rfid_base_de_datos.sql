-- Base de datos proyecto_acceso (para InfinityFree / phpMyAdmin)
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;

DROP TABLE IF EXISTS `lectores`;
CREATE TABLE `lectores` (
  `id_lector` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(50) NOT NULL,
  `ubicacion` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id_lector`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `lectores` (`id_lector`,`nombre`,`ubicacion`) VALUES
(1,'Puerta principal','Entrada del laboratorio');

DROP TABLE IF EXISTS `usuarios`;
CREATE TABLE `usuarios` (
  `id_usuario` int(11) NOT NULL AUTO_INCREMENT,
  `nombres` varchar(80) NOT NULL,
  `apellidos` varchar(80) NOT NULL,
  `codigo` varchar(20) DEFAULT NULL,
  `rol` varchar(20) NOT NULL DEFAULT 'estudiante',
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_usuario`),
  UNIQUE KEY `codigo` (`codigo`)
) ENGINE=InnoDB AUTO_INCREMENT=24 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `usuarios` (`id_usuario`,`nombres`,`apellidos`,`codigo`,`rol`,`activo`,`creado_en`) VALUES
(3,'Usuario','Prueba Tres','U003','estudiante',1,'2026-10-25 11:55:31'),
(18,'USUARIO PRUEBA D','','U018','estudiante',1,'2026-11-29 01:55:11'),
(23,'RUTH CUY OPRESOR','','U023','estudiante',1,'2026-12-03 14:11:58');

DROP TABLE IF EXISTS `tarjetas`;
CREATE TABLE `tarjetas` (
  `id_tarjeta` int(11) NOT NULL AUTO_INCREMENT,
  `uid` varchar(20) NOT NULL,
  `id_usuario` int(11) NOT NULL,
  `estado` enum('activa','bloqueada','perdida') NOT NULL DEFAULT 'activa',
  `asignada_en` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_tarjeta`),
  UNIQUE KEY `uid` (`uid`),
  KEY `fk_tarjeta_usuario` (`id_usuario`),
  CONSTRAINT `fk_tarjeta_usuario` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`)
) ENGINE=InnoDB AUTO_INCREMENT=25 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `tarjetas` (`id_tarjeta`,`uid`,`id_usuario`,`estado`,`asignada_en`) VALUES
(3,'CCCC0003',3,'bloqueada','2026-10-25 11:55:31'),
(24,'8A6BEE8B',23,'activa','2026-12-03 14:11:59');

DROP TABLE IF EXISTS `accesos`;
CREATE TABLE `accesos` (
  `id_acceso` int(11) NOT NULL AUTO_INCREMENT,
  `uid_leido` varchar(20) NOT NULL,
  `id_tarjeta` int(11) DEFAULT NULL,
  `id_lector` int(11) NOT NULL,
  `fecha_hora` timestamp NOT NULL DEFAULT current_timestamp(),
  `resultado` enum('permitido','denegado') NOT NULL,
  `motivo` varchar(60) DEFAULT NULL,
  `nombre_usuario` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`id_acceso`),
  KEY `fk_acceso_tarjeta` (`id_tarjeta`),
  KEY `fk_acceso_lector` (`id_lector`),
  KEY `idx_fecha` (`fecha_hora`),
  KEY `idx_uid` (`uid_leido`),
  CONSTRAINT `fk_acceso_lector` FOREIGN KEY (`id_lector`) REFERENCES `lectores` (`id_lector`),
  CONSTRAINT `fk_acceso_tarjeta` FOREIGN KEY (`id_tarjeta`) REFERENCES `tarjetas` (`id_tarjeta`)
) ENGINE=InnoDB AUTO_INCREMENT=193 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `accesos` (`id_acceso`,`uid_leido`,`id_tarjeta`,`id_lector`,`fecha_hora`,`resultado`,`motivo`,`nombre_usuario`) VALUES
(1,'AAAA0001',NULL,1,'2026-10-25 11:55:31','permitido','tarjeta activa','NO REGISTRADA'),
(2,'BBBB0002',NULL,1,'2026-10-25 11:55:31','permitido','tarjeta activa','USUARIO PRUEBA DOS'),
(3,'CCCC0003',3,1,'2026-10-25 11:55:31','denegado','tarjeta bloqueada','NO REGISTRADA'),
(4,'ZZZZ9999',NULL,1,'2026-10-25 11:55:31','denegado','tarjeta no registrada','NO REGISTRADA'),
(155,'8A6BEE8B',NULL,1,'2026-11-30 20:11:26','denegado','tarjeta no registrada','NO REGISTRADA'),
(190,'8A6BEE8B',24,1,'2026-12-10 13:14:43','permitido','tarjeta activa','RUTH CUY OPRESOR '),
(191,'8A6BEE8B',24,1,'2026-12-10 13:32:22','permitido','tarjeta activa','RUTH CUY OPRESOR '),
(192,'8A6BEE8B',24,1,'2026-12-10 13:32:47','permitido','tarjeta activa','RUTH CUY OPRESOR ');

SET FOREIGN_KEY_CHECKS=1;
