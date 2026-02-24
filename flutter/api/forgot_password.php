<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once '../PHPMailer-master/src/PHPMailer.php';
require_once '../PHPMailer-master/src/SMTP.php';
require_once '../PHPMailer-master/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Database & Email Config
$db_host = 'localhost';
$db_name = 'cdonhs_shs_database_2_0';
$db_user = 'root';
$db_pass = '';

$smtp_host = 'smtp.gmail.com';
$smtp_port = 587;
$smtp_username = 'cdonhsshsacc@gmail.com';           
$smtp_password = 'aqfxwgrkthqmkvbs';      
$from_email = 'cdonhsshsacc@gmail.com';              
$from_name = 'Cagayan de Oro National High School - SHS';

try {
    $pdo = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit();
}

$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? '';

function sendResetEmail($email, $name, $OTPCode) {
    global $smtp_host, $smtp_port, $smtp_username, $smtp_password, $from_email, $from_name;
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = $smtp_host;
        $mail->SMTPAuth = true;
        $mail->Username = $smtp_username;
        $mail->Password = $smtp_password;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = $smtp_port;
        $mail->setFrom($from_email, $from_name);
        $mail->addAddress($email, $name);
        $mail->isHTML(true);
        $mail->Subject = 'Password Reset Code - ' . $from_name;
        $mail->Body =
        "<!DOCTYPE html>
        <html>

<head>
    <style>
        body {
            font-family: Arial, sans-serif;
            line-height: 1.6;
            color: #333;
            max-width: 600px;
            margin: 0 auto
        }

        .container {
            background: linear-gradient(135deg, #1E3A8A 0%, #2563EB 100%);
            padding: 40px 20px;
            border-radius: 10px
        }

        .content {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1)
        }

        .header {
            text-align: center;
            color: #1E3A8A;
            margin-bottom: 30px
        }

        .code-box {
            background: #FBBF24;
            padding: 20px;
            border-radius: 8px;
            text-align: center;
            margin: 30px 0
        }

        .code {
            font-size: 36px;
            font-weight: bold;
            letter-spacing: 8px;
            color: #1F2937
        }

        .warning {
            background: #FEE2E2;
            border-left: 4px solid #EF4444;
            padding: 15px;
            margin: 20px 0;
            border-radius: 4px
        }

        .footer {
            text-align: center;
            margin-top: 30px;
            color: #6B7280;
            font-size: 12px
        }
    </style>
</head>

<body>
    <div class='container'>
        <div class='content'>
            <div class='header'>
                <h1>🔐 Password OTP Request</h1>
            </div>
            <p>Hi <strong>$name</strong>,</p>
            <p>We received a request to reset your password for your CDONHS SHS account. Use the code below to complete the password reset process in your app:</p>
            <div class='code-box'>
                <div class='code'>$OTPCode</div>
            </div>
            <div class='warning'><strong>⚠️ Important:</strong>
                <ul style='margin:10px 0;padding-left:20px'>
                    <li>This code is valid for <strong>15 minutes</strong></li>
                    <li>Do not share this code with anyone</li>
                    <li>If you didn't request this, please ignore this email</li>
                </ul>
            </div>
            <p style='margin-top:30px'>Enter this code in your app to set a new password.</p>
            <p style='margin-top:20px'>Best regards,<br><strong>$from_name</strong></p>
            <div class='footer'>
                <p>This is an automated email. Please do not reply.</p>
                <p>If you didn't request this password reset, you can safely ignore this email.</p>
            </div>
        </div>
    </div>
</body>

</html>";
        $mail->AltBody = "Hi $name,\n\nYour reset code is: $OTPCode\n\nThis code is valid for 15 minutes.\n\nBest regards,\n$from_name";
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Email failed: {$mail->ErrorInfo}");
        return false;
    }
}

if ($action === 'request_reset') {
    $email = $input['email'] ?? '';
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Invalid email']);
        exit();
    }
    try {
        $stmt = $pdo->prepare("SELECT u.user_id, u.username, sa.email, sa.first_name, sa.last_name FROM users u INNER JOIN student_applications sa ON u.application_id = sa.application_id WHERE sa.email = ? AND u.role_id = 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            echo json_encode(['success' => false, 'message' => 'Email not found']);
            exit();
        }
        $OTPCode = sprintf('%06d', mt_rand(0, 999999));
        $expiresAt = date('Y-m-d H:i:s', strtotime('+15 minutes'));
        $stmt = $pdo->prepare("INSERT INTO password_resets (user_id, otp_code, expires_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE otp_code = VALUES(otp_code), expires_at = VALUES(expires_at), created_at = CURRENT_TIMESTAMP");
        $stmt->execute([$user['user_id'], $OTPCode, $expiresAt]);
        $fullName = trim($user['first_name'] . ' ' . $user['last_name']);
        $emailSent = sendResetEmail($user['email'], $fullName, $OTPCode);
        if ($emailSent) {
            $emailParts = explode('@', $user['email']);
            $maskedEmail = substr($emailParts[0], 0, 3) . '***@' . $emailParts[1];
            echo json_encode(['success' => true, 'message' => 'Reset code sent', 'email' => $maskedEmail, 'expires_in' => '15 minutes']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to send email']);
        }
    } catch(PDOException $e) {
        error_log("DB error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Database error']);
    }
}
elseif ($action === 'verify_and_reset') {
    $email = $input['email'] ?? '';
    $OTPCode = $input['otp_code'] ?? '';
    $newPassword = $input['new_password'] ?? '';
    if (empty($email) || empty($OTPCode) || empty($newPassword)) {
        echo json_encode(['success' => false, 'message' => 'All fields required']);
        exit();
    }
    if (strlen($newPassword) < 8 || strlen($newPassword) > 12) {
        echo json_encode(['success' => false, 'message' => 'Password must be 8-12 characters']);
        exit();
    }
    try {
        $stmt = $pdo->prepare("SELECT u.user_id FROM users u INNER JOIN student_applications sa ON u.application_id = sa.application_id WHERE sa.email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            echo json_encode(['success' => false, 'message' => 'Email not found']);
            exit();
        }
        $stmt = $pdo->prepare("SELECT * FROM password_resets WHERE user_id = ? AND otp_code = ? AND expires_at > NOW()");
        $stmt->execute([$user['user_id'], $OTPCode]);
        $reset = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$reset) {
            $stmt = $pdo->prepare("SELECT * FROM password_resets WHERE user_id = ? AND otp_code = ?");
            $stmt->execute([$user['user_id'], $OTPCode]);
            $expired = $stmt->fetch(PDO::FETCH_ASSOC);
            echo json_encode(['success' => false, 'message' => $expired ? 'OTP expired. Request new one.' : 'Invalid OTP code']);
            exit();
        }
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE user_id = ?");
        $stmt->execute([$hashedPassword, $user['user_id']]);
        $stmt = $pdo->prepare("DELETE FROM password_resets WHERE user_id = ?");
        $stmt->execute([$user['user_id']]);
        echo json_encode(['success' => true, 'message' => 'Password reset successfully']);
    } catch(PDOException $e) {
        error_log("DB error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Database error']);
    }
}
else {
    echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
?>