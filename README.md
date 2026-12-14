# GlucoMonitor Web - Sistema de Monitoreo y Control Glucémico

Aplicación web desarrollada como trabajo práctico integrador para el Coloquio Final de **Programación III** – Tecnicatura Superior en Análisis y Desarrollo de Software (**Instituto Superior Gaspar L. Benavento**).

## Descripción del Problema y Solución
Las personas con diabetes y sus cuidadores necesitan llevar un registro claro y en tiempo real de sus mediciones de glucosa, aplicación de insulina e ingesta de carbohidratos. **GlucoMonitor Web** ofrece un tablero tipo SPA (Single Page Application) con alertas visuales según rangos objetivos personalizados, reportes estadísticos por período y auditoría completa de modificaciones.

## Tecnologías Utilizadas
* **Frontend:** HTML5, CSS3, JavaScript (ES6) y jQuery 3.7 (comunicación asíncrona vía AJAX).
* **Backend:** PHP 8+ (arquitectura API REST ligera con PDO y consultas preparadas).
* **Base de Datos:** MySQL / MariaDB (motor InnoDB, normalización 3FN, *Soft Delete* y tabla de auditoría).

## Estructura del Proyecto
* `api/`: Endpoints PHP (`mediciones.php` y `reportes.php`) que responden en JSON.
* `config/`: Configuración de acceso a base de datos (`conexion.ejemplo.php`).
* `css/` y `js/`: Hojas de estilo y lógica del cliente en jQuery.
* `database/base_datos.sql`: Script de creación de base de datos, tablas y datos iniciales.
* `documentos/`: Modelo Entidad-Relación (`der.png`).

## Instrucciones de Instalación y Uso
1. Clonar o descargar este repositorio dentro de la carpeta pública de su servidor local (`htdocs` en XAMPP o `www` en Laragon).
2. Importar el archivo `database/base_datos.sql` desde phpMyAdmin o consola MySQL para crear la base `monitor_glucosa`.
3. Copiar `config/conexion.ejemplo.php` como `config/conexion.php` y completar con las credenciales locales de MySQL.
4. Iniciar Apache y MySQL, y abrir `http://localhost/MONITOR-GLUCOSA/` en el navegador.

## Mejoras Futuras (Autocrítica)
* Incorporar un endpoint de lectura ligera en JSON para conectar un display físico basado en microcontrolador **ESP32** con pantalla OLED que muestre la última lectura en tiempo real en el hogar.
* Implementar exportación directa de reportes clínicos a PDF y gráficos de curva glucémica diaria.
* El sistema está diseñado con arquitectura desacoplada vía JSON para consumir en el futuro un servicio externo tipo LibreLinkUp con un sensor ESP32, pero por falta de API pública oficial de Abbott se resolvió mediante carga manual.

## Autor y Licencia
* **Autor:** Daián Alejandro Valente
* **Asignatura:** Programación III – Instituto Superior Gaspar L. Benavento
* **Licencia:** Este proyecto se distribuye bajo licencia **MIT** (ver archivo `LICENSE`).