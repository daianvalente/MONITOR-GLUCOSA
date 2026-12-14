<?php 
header('Content-Type: application/json; charset=utf-8');
require_once '../config/conexion.php';

$tipo = $_GET['tipo'] ?? 'estadisticas';

try {
    if ($tipo === 'auditoria') {
        $sql = "SELECT a.*, u.nombre AS usuario_nombre
                FROM auditoria_mediciones a
                INNER JOIN usuarios u ON a.id_usuario_accion = u.id_usuario
                ORDER BY a.fecha_accion DESC, a.id_auditoria DESC";
        $stmt = $pdo->query($sql);
        echo json_encode(['exito' => true, 'datos' => $stmt->fetchAll()]);
        exit;
    }

    $desde = $_GET['desde'] ?? date('Y-m-01');
    $hasta = $_GET['hasta'] ?? date('Y-m-d');

    // 1. Resumen general (KPIs)
    $sql = "SELECT
                COUNT(*) AS total_mediciones,
                ROUND(AVG(m.valor_glucosa), 1) AS promedio_glucosa,
                MIN(m.valor_glucosa) AS minimo,
                MAX(m.valor_glucosa) AS maximo,
                MAX(u.rango_min) AS rango_min,
                MAX(u.rango_max) AS rango_max,
                SUM(CASE WHEN m.valor_glucosa < u.rango_min THEN 1 ELSE 0 END) AS episodios_hipo,
                SUM(CASE WHEN m.valor_glucosa > u.rango_max THEN 1 ELSE 0 END) AS episodios_hiper,
                SUM(CASE WHEN m.valor_glucosa BETWEEN u.rango_min AND u.rango_max THEN 1 ELSE 0 END) AS en_rango,
                ROUND(SUM(m.insulina_unidades), 1) AS total_insulina
            FROM mediciones m
            INNER JOIN usuarios u ON m.id_usuario = u.id_usuario
            WHERE m.activo = 1
              AND DATE(m.fecha_hora) BETWEEN :desde AND :hasta";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':desde' => $desde, ':hasta' => $hasta]);
    $resumen = $stmt->fetch();

    $total = (int)$resumen['total_mediciones'];
    $resumen['porcentaje_en_rango'] = $total > 0 ? round(($resumen['en_rango'] / $total) * 100, 1) : 0;

    // 2. Desglose por momento del día (dónde ocurren hipo e hiper)
    $sqlMomentos = "SELECT
                        mom.descripcion AS momento,
                        COUNT(*) AS cantidad,
                        ROUND(AVG(m.valor_glucosa), 1) AS promedio,
                        SUM(CASE WHEN m.valor_glucosa < u.rango_min THEN 1 ELSE 0 END) AS hipos,
                        SUM(CASE WHEN m.valor_glucosa > u.rango_max THEN 1 ELSE 0 END) AS hipers
                    FROM mediciones m
                    INNER JOIN momentos_medicion mom ON m.id_momento = mom.id_momento
                    INNER JOIN usuarios u ON m.id_usuario = u.id_usuario
                    WHERE m.activo = 1
                      AND DATE(m.fecha_hora) BETWEEN :desde AND :hasta
                    GROUP BY mom.id_momento, mom.descripcion
                    ORDER BY mom.id_momento ASC";
    $stmtMom = $pdo->prepare($sqlMomentos);
    $stmtMom->execute([':desde' => $desde, ':hasta' => $hasta]);
    $porMomento = $stmtMom->fetchAll();

    // 3. Línea de tiempo de 24 horas (promedio agrupado por hora 0 a 23)
    $sqlHoras = "SELECT
                    HOUR(m.fecha_hora) AS hora,
                    ROUND(AVG(m.valor_glucosa), 1) AS promedio_hora
                 FROM mediciones m
                 WHERE m.activo = 1
                   AND DATE(m.fecha_hora) BETWEEN :desde AND :hasta
                 GROUP BY HOUR(m.fecha_hora)
                 ORDER BY hora ASC";
    $stmtHoras = $pdo->prepare($sqlHoras);
    $stmtHoras->execute([':desde' => $desde, ':hasta' => $hasta]);
    $porHora = $stmtHoras->fetchAll();

    echo json_encode([
        'exito'       => true,
        'datos'       => $resumen,
        'por_momento' => $porMomento,
        'por_hora'    => $porHora
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['exito' => false, 'mensaje' => 'Error al generar el reporte.']);
}