<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json');

// Secret key for HMAC - CHANGE THIS TO SOMETHING RANDOM
define('CAPTCHA_SECRET', 'kJ8mN2pQ5rS9tU3vX7yZ1aC4eF6gH0iL');

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "cdonhs_shs_database_2_0";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die(json_encode(['success' => false, 'message' => 'Database connection failed']));
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? '';

// Generate Captcha
if ($action === 'get_captcha') {
    $num1 = rand(1, 10);
    $num2 = rand(1, 10);
    $answer = $num1 + $num2;
    $timestamp = time();
    
    // Create a secure token containing the answer
    $token_data = $answer . '|' . $timestamp;
    $signature = hash_hmac('sha256', $token_data, CAPTCHA_SECRET);
    $token = base64_encode($token_data . '|' . $signature);
    
    echo json_encode([
        'success' => true,
        'num1' => $num1,
        'num2' => $num2,
        'token' => $token
    ]);
    exit();
}

// Login
$username = $input['username'] ?? '';
$password = $input['password'] ?? '';
$captcha = $input['captcha'] ?? '';
$captcha_token = $input['captcha_token'] ?? '';

// Validate captcha token exists
if (empty($captcha_token)) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid captcha token'
    ]);
    exit();
}

// Decode and verify token
try {
    $decoded = base64_decode($captcha_token);
    $parts = explode('|', $decoded);
    
    if (count($parts) !== 3) {
        throw new Exception('Invalid token format');
    }
    
    list($stored_answer, $timestamp, $received_signature) = $parts;
    
    // Verify signature
    $token_data = $stored_answer . '|' . $timestamp;
    $expected_signature = hash_hmac('sha256', $token_data, CAPTCHA_SECRET);
    
    if (!hash_equals($expected_signature, $received_signature)) {
        throw new Exception('Invalid token signature');
    }
    
    // Check if token expired (5 minutes)
    if (time() - intval($timestamp) > 300) {
        echo json_encode([
            'success' => false,
            'message' => 'Captcha expired. Please refresh.'
        ]);
        exit();
    }
    
    // Verify captcha answer
    if (intval($captcha) !== intval($stored_answer)) {
        echo json_encode([
            'success' => false,
            'message' => 'Invalid captcha answer'
        ]);
        exit();
    }
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid captcha'
    ]);
    exit();
}

// Validate input
if (empty($username) || empty($password)) {
    echo json_encode([
        'success' => false,
        'message' => 'Username and password are required'
    ]);
    exit();
}

// Query user with role
$stmt = $conn->prepare("
    SELECT u.user_id, u.username, u.password, u.role_id, u.status, u.first_login, r.role_name 
    FROM users u 
    LEFT JOIN roles r ON u.role_id = r.role_id 
    WHERE u.username = ? AND u.status = 'Active'
");

$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid credentials'
    ]);
    $stmt->close();
    $conn->close();
    exit();
}

$user = $result->fetch_assoc();

// Verify password
if (password_verify($password, $user['password'])) {
    // Determine role string
    $role = '';
    if ($user['role_id'] == 1) {
        $role = 'student';
    } elseif ($user['role_id'] == 3) {
        $role = 'teacher';
    } elseif ($user['role_id'] == 2) {
        $role = 'admin';
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'Login successful',
        'data' => [
            'user_id' => $user['user_id'],
            'username' => $user['username'],
            'role_id' => $user['role_id'],
            'role' => $role,
            'first_login' => $user['first_login'] == 1
        ]
    ]);
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid credentials'
    ]);
}

$stmt->close();
$conn->close();
?>