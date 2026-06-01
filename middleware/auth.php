<?php
/* =========================
   AUTH MIDDLEWARE
========================= */

/* =========================
   GET BEARER TOKEN
========================= */
if (!function_exists('get_bearer_token')) {
    function get_bearer_token() {

        $headers = [];

        if (function_exists('getallheaders')) {
            $headers = getallheaders();
        }

        $authHeader = '';

        /* header check */
        if (is_array($headers)) {
            foreach ($headers as $key => $value) {
                if (strtolower($key) === 'authorization') {
                    $authHeader = $value;
                    break;
                }
            }
        }

        /* fallback */
        if (!$authHeader && isset($_SERVER['HTTP_AUTHORIZATION'])) {
            $authHeader = $_SERVER['HTTP_AUTHORIZATION'];
        }

        if (!$authHeader && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $authHeader = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }

        if (!$authHeader) {
            return null;
        }

        /* extract token */
        if (preg_match('/Bearer\s(\S+)/i', $authHeader, $matches)) {
            return $matches[1];
        }

        return null;
    }
}

/* =========================
   GET AUTH USER
========================= */
if (!function_exists('get_authenticated_user')) {
    function get_authenticated_user() {

        $token = get_bearer_token();

        if (!$token) {
            return false;
        }

        try {

            /* =========================
               JWT DECODE (MATCH YOUR jwt.php)
            ========================== */

            if (function_exists('decode_jwt')) {
                $payload = decode_jwt($token);
            } elseif (function_exists('verify_jwt')) {
                $payload = verify_jwt($token);
            } elseif (function_exists('jwt_decode')) {
                $payload = jwt_decode($token);
            } else {
                return false;
            }

            if (!$payload) {
                return false;
            }

            /* object → array */
            if (is_object($payload)) {
                $payload = (array)$payload;
            }

            return $payload;

        } catch (Throwable $e) {
            return false;
        }
    }
}

/* =========================
   REQUIRE ROLE
========================= */
if (!function_exists('require_role')) {
    function require_role(array $allowedRoles = []) {

        $user = get_authenticated_user();

        if (!$user) {
            http_response_code(401);
            echo json_encode([
                "success"=>false,
                "message"=>"Unauthorized"
            ]);
            exit;
        }

        $role = $user['role'] ?? '';

        if (!in_array($role, $allowedRoles, true)) {
            http_response_code(403);
            echo json_encode([
                "success"=>false,
                "message"=>"Access denied"
            ]);
            exit;
        }

        return $user;
    }
}