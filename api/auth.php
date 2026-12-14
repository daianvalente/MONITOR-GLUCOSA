<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once '../config/conexion.php';

$metodo = $_SERVER['REQUEST_METHOD'];

// Verificar si ya hay sesión abierta al cargar la página
if ($metodo === 'GET') {
    if (isset($_SESSION['id_usuario'])) {
        echo json_encode([
            'logueado' => true,
            'usuario'  => [
                'id'     => $_SESSION['id_usuario'],
                'nombre' => $_SESSION['nombre'],
                'rol'    => $_SESSION['rol']
            ]
        ]);
    } else {
        echo json_encode(['logueado' => false]);
    }
    exit;
}

if ($metodo === 'POST') {
    $accion = $_POST['accion'] ?? 'login';

    if ($accion === 'logout') {
        session_unset();
        session_destroy();
        echo json_encode(['exito' => true, 'mensaje' => 'Sesión cerrada.']);
        exit;
    }

    if ($accion === 'login') {
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($email === '' || $password === '') {
            http_response_code(400);
            echo json_encode(['exito' => false, 'mensaje' => 'Completá email y contraseña.']);
            exit;
        }

        try {
            $stmt = $pdo->prepare("SELECT id_usuario, nombre, password_hash, rol FROM usuarios WHERE email = :email AND activo = 1 LIMIT 1");
            $stmt->execute([':email' => $email]);
            $usuario = $stmt->fetch();

            if ($usuario && password_verify($password, $usuario['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['id_usuario'] = $usuario['id_usuario'];
                $_SESSION['nombre']     = $usuario['nombre'];
                $_SESSION['rol']        = $usuario['rol'];

                echo json_encode([
                    'exito'   => true,
                    'usuario' => [
                        'id'     => $usuario['id_usuario'],
                        'nombre' => $usuario['nombre'],
                        'rol'    => $usuario['rol']
                    ]
                ]);
            } else {
                http_response_code(401);
                echo json_encode(['exito' => false, 'mensaje' => 'Credenciales incorrectas o usuario inactivo.']);
            }
        } catch (PDOException $e) {
            http_response_code(500);
            echo json_encode(['exito' => false, 'mensaje' => 'Error interno al autenticar.']);
        }
        exit;
    }
}