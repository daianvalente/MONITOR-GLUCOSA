<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once '../config/conexion.php';

// Verificar que el usuario tenga una sesión activa
if (!isset($_SESSION['id_usuario'])) {
    http_response_code(401);
    echo json_encode(['exito' => false, 'mensaje' => 'No autorizado. Iniciá sesión para continuar.']);
    exit;
}

$id_usuario  = (int)$_SESSION['id_usuario'];
$rol_usuario = $_SESSION['rol'] ?? 'paciente';
$metodo      = $_SERVER['REQUEST_METHOD'];

// 1. PETICIONES GET: Listar mediciones activas o momentos de medición
if ($metodo === 'GET') {
    $accion = $_GET['accion'] ?? 'listar';

    try {
        if ($accion === 'momentos') {
            $stmt = $pdo->query("SELECT id_momento, descripcion FROM momentos_medicion ORDER BY id_momento ASC");
            echo json_encode(['exito' => true, 'datos' => $stmt->fetchAll()]);
            exit;
        }

        // Listar mediciones activas (activo = 1) uniendo con el catálogo de momentos y usuario
        $sql = "SELECT m.*, mom.descripcion AS momento_nombre, u.rango_min, u.rango_max
                FROM mediciones m
                INNER JOIN momentos_medicion mom ON m.id_momento = mom.id_momento
                INNER JOIN usuarios u ON m.id_usuario = u.id_usuario
                WHERE m.activo = 1
                ORDER BY m.fecha_hora DESC, m.id_medicion DESC";
        $stmt = $pdo->query($sql);
        echo json_encode(['exito' => true, 'datos' => $stmt->fetchAll()]);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['exito' => false, 'mensaje' => 'Error al consultar las mediciones.']);
    }
    exit;
}

// 2. PETICIONES POST: Crear, Editar o Anular (Soft Delete)
if ($metodo === 'POST') {
    $accion = $_POST['accion'] ?? 'crear';

    try {
        $pdo->beginTransaction();

        // Bloquear escritura si el usuario tiene perfil de cuidador
        if ($rol_usuario === 'cuidador') {
            throw new Exception('El perfil Cuidador tiene permisos de solo lectura.');
        }

        if ($accion === 'crear') {
            $id_momento    = (int)($_POST['id_momento'] ?? 0);
            $valor_glucosa = (int)($_POST['valor_glucosa'] ?? 0);
            $tendencia     = $_POST['tendencia'] ?? 'estable';
            $insulina      = (float)($_POST['insulina_unidades'] ?? 0);
            $carbos        = (int)($_POST['carbohidratos_gr'] ?? 0);
            $observaciones = trim($_POST['observaciones'] ?? '');
            $fecha_hora    = $_POST['fecha_hora'] ?? date('Y-m-d H:i:s');

            if ($valor_glucosa <= 0 || $id_momento <= 0) {
                throw new Exception('El valor de glucosa y el momento son obligatorios.');
            }

            $sql = "INSERT INTO mediciones (id_usuario, id_momento, valor_glucosa, tendencia, insulina_unidades, carbohidratos_gr, observaciones, fecha_hora)
                    VALUES (:usuario, :momento, :glucosa, :tendencia, :insulina, :carbos, :obs, :fecha)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':usuario'   => $id_usuario,
                ':momento'   => $id_momento,
                ':glucosa'   => $valor_glucosa,
                ':tendencia' => $tendencia,
                ':insulina'  => $insulina,
                ':carbos'    => $carbos,
                ':obs'       => $observaciones,
                ':fecha'     => str_replace('T', ' ', $fecha_hora)
            ]);

            $nuevo_id = $pdo->lastInsertId();

            // Registro en auditoría
            $sqlAudit = "INSERT INTO auditoria_mediciones (id_medicion, id_usuario_accion, accion, valor_anterior, valor_nuevo, detalle)
                         VALUES (:id_med, :id_usu, 'ALTA', NULL, :val_nuevo, 'Registro inicial de medición')";
            $pdo->prepare($sqlAudit)->execute([
                ':id_med'    => $nuevo_id,
                ':id_usu'    => $id_usuario,
                ':val_nuevo' => $valor_glucosa
            ]);

            $pdo->commit();
            echo json_encode(['exito' => true, 'mensaje' => 'Medición registrada correctamente.']);

        } elseif ($accion === 'editar') {
            $id_medicion   = (int)($_POST['id_medicion'] ?? 0);
            $id_momento    = (int)($_POST['id_momento'] ?? 0);
            $valor_glucosa = (int)($_POST['valor_glucosa'] ?? 0);
            $tendencia     = $_POST['tendencia'] ?? 'estable';
            $insulina      = (float)($_POST['insulina_unidades'] ?? 0);
            $carbos        = (int)($_POST['carbohidratos_gr'] ?? 0);
            $observaciones = trim($_POST['observaciones'] ?? '');
            $fecha_hora    = $_POST['fecha_hora'] ?? date('Y-m-d H:i:s');

            // Obtener valor anterior para trazabilidad
            $stmtPrev = $pdo->prepare("SELECT valor_glucosa FROM mediciones WHERE id_medicion = ? AND activo = 1");
            $stmtPrev->execute([$id_medicion]);
            $anterior = $stmtPrev->fetch();

            if (!$anterior) {
                throw new Exception('La medición no existe o ya fue anulada.');
            }

            $sql = "UPDATE mediciones
                    SET id_momento = :momento, valor_glucosa = :glucosa, tendencia = :tendencia,
                        insulina_unidades = :insulina, carbohidratos_gr = :carbos,
                        observaciones = :obs, fecha_hora = :fecha
                    WHERE id_medicion = :id";
            $pdo->prepare($sql)->execute([
                ':momento'   => $id_momento,
                ':glucosa'   => $valor_glucosa,
                ':tendencia' => $tendencia,
                ':insulina'  => $insulina,
                ':carbos'    => $carbos,
                ':obs'       => $observaciones,
                ':fecha'     => str_replace('T', ' ', $fecha_hora),
                ':id'        => $id_medicion
            ]);

            $detalle = "Se modificó glucosa de {$anterior['valor_glucosa']} a {$valor_glucosa} mg/dL";
            $sqlAudit = "INSERT INTO auditoria_mediciones (id_medicion, id_usuario_accion, accion, valor_anterior, valor_nuevo, detalle)
                         VALUES (:id_med, :id_usu, 'MODIFICACION', :val_ant, :val_nuevo, :detalle)";
            $pdo->prepare($sqlAudit)->execute([
                ':id_med'    => $id_medicion,
                ':id_usu'    => $id_usuario,
                ':val_ant'   => $anterior['valor_glucosa'],
                ':val_nuevo' => $valor_glucosa,
                ':detalle'   => $detalle
            ]);

            $pdo->commit();
            echo json_encode(['exito' => true, 'mensaje' => 'Medición actualizada con éxito.']);

        } elseif ($accion === 'eliminar') {
            $id_medicion = (int)($_POST['id_medicion'] ?? 0);
            $motivo      = trim($_POST['motivo_baja'] ?? 'Anulación manual por el usuario');

            $stmtPrev = $pdo->prepare("SELECT valor_glucosa FROM mediciones WHERE id_medicion = ? AND activo = 1");
            $stmtPrev->execute([$id_medicion]);
            $anterior = $stmtPrev->fetch();

            if (!$anterior) {
                throw new Exception('El registro no está activo.');
            }

            // Soft Delete: no se usa DELETE, se cambia activo a 0
            $sql = "UPDATE mediciones SET activo = 0, fecha_baja = NOW(), motivo_baja = :motivo WHERE id_medicion = :id";
            $pdo->prepare($sql)->execute([
                ':motivo' => $motivo,
                ':id'     => $id_medicion
            ]);

            $sqlAudit = "INSERT INTO auditoria_mediciones (id_medicion, id_usuario_accion, accion, valor_anterior, valor_nuevo, detalle)
                         VALUES (:id_med, :id_usu, 'BAJA_LOGICA', :val_ant, NULL, :detalle)";
            $pdo->prepare($sqlAudit)->execute([
                ':id_med'  => $id_medicion,
                ':id_usu'  => $id_usuario,
                ':val_ant' => $anterior['valor_glucosa'],
                ':detalle' => "Baja lógica. Motivo: " . $motivo
            ]);

            $pdo->commit();
            echo json_encode(['exito' => true, 'mensaje' => 'Medición anulada (Soft Delete) y auditada.']);
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(400);
        echo json_encode(['exito' => false, 'mensaje' => $e->getMessage()]);
    }
    exit;
}