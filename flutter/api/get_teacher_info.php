<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

include __DIR__ . '/Connection.php';

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    // Validate input
    if (!isset($input['user_id'])) {
        echo json_encode([
            'success' => false,
            'message' => 'User ID is required'
        ]);
        exit();
    }
    
    $user_id = $input['user_id'];
    
    // Get teacher information by joining users → teachers → teacher_applications → teacher_advisory
    $stmt = $connection->prepare("
        SELECT 
            t.teacher_id,
            t.school_id as employee_id,
            ta.first_name,
            ta.middle_name,
            ta.last_name,
            ta.extension_name,
            ta.gender,
            ta.date_of_birth,
            ta.contact_number,
            ta.email,
            CONCAT_WS(', ', ta.house_number_street, ta.barangay, ta.city_municipality, ta.province) as address,
            ta.highest_education,
            ta.specialization,
            t.employment_status,
            t.date_hired,
            tadv.teacher_advisory_id as advisory_id,
            tadv.strand_id,
            str.strand_name,
            tadv.grade_level,
            tadv.section_id,
            sec.section_name,
            u.username,
            u.status as account_status
        FROM users u
        INNER JOIN teachers t ON u.school_id = t.school_id
        INNER JOIN teacher_applications ta ON t.application_id = ta.teacher_application_id
        LEFT JOIN teacher_advisory tadv ON t.teacher_id = tadv.teacher_id
        LEFT JOIN strands str ON tadv.strand_id = str.strand_id
        LEFT JOIN section sec ON tadv.section_id = sec.section_id
        WHERE u.user_id = ?
        LIMIT 1
    ");
    
    if (!$stmt) {
        echo json_encode([
            'success' => false,
            'message' => 'Database prepare error: ' . $connection->error
        ]);
        exit();
    }
    
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $teacher = $result->fetch_assoc();
        
        // Format full name
        $fullName = trim($teacher['first_name'] . ' ' . 
                        ($teacher['middle_name'] ? $teacher['middle_name'] . ' ' : '') . 
                        $teacher['last_name'] . 
                        ($teacher['extension_name'] ? ' ' . $teacher['extension_name'] : ''));
        
        echo json_encode([
            'success' => true,
            'message' => 'Teacher information retrieved successfully',
            'data' => [
                'teacher_id' => (int)$teacher['teacher_id'],
                'employee_id' => (string)$teacher['employee_id'],
                'first_name' => $teacher['first_name'],
                'middle_name' => $teacher['middle_name'],
                'last_name' => $teacher['last_name'],
                'extension_name' => $teacher['extension_name'],
                'full_name' => $fullName,
                'gender' => $teacher['gender'],
                'date_of_birth' => $teacher['date_of_birth'],
                'contact_number' => $teacher['contact_number'],
                'email' => $teacher['email'],
                'address' => $teacher['address'],
                'highest_education' => $teacher['highest_education'],
                'specialization' => $teacher['specialization'],
                'employment_status' => $teacher['employment_status'],
                'date_hired' => $teacher['date_hired'],
                'advisory_id' => $teacher['advisory_id'] ? (int)$teacher['advisory_id'] : null,
                'strand_id' => $teacher['strand_id'] ? (int)$teacher['strand_id'] : null,
                'strand_name' => $teacher['strand_name'],
                'grade_level' => $teacher['grade_level'] ? (int)$teacher['grade_level'] : null,
                'section_id' => $teacher['section_id'] ? (int)$teacher['section_id'] : null,
                'section_name' => $teacher['section_name'],
                'username' => $teacher['username'],
                'account_status' => $teacher['account_status']
            ]
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Teacher information not found for user_id: ' . $user_id
        ]);
    }
    
    $stmt->close();
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request method'
    ]);
}

$connection->close();
?>