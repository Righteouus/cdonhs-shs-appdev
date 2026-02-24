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
    
    // Get student information by joining users → students → student_applications
    $stmt = $connection->prepare("
        SELECT 
            st.student_id,
            sa.lrn,
            sa.first_name,
            sa.middle_name,
            sa.last_name,
            sa.extension_name as suffix,
            sa.gender as sex,
            sa.date_of_birth as birthdate,
            '' as birthplace,
            sa.contact_number,
            sa.email,
            CONCAT_WS(', ', sa.house_number_street, sa.barangay, sa.city_municipality, sa.province) as address,
            sa.father_guardian_name,
            sa.father_guardian_contact,
            sa.mother_guardian_name,
            sa.mother_guardian_contact,
            ss.strand_id,
            str.strand_name,
            str.strand_name as strand_code,
            ss.grade_level,
            ss.section_id,
            sec.section_name,
            '' as school_year,
            st.enlistment_status,
            u.username,
            u.status as account_status
        FROM users u
        INNER JOIN students st ON u.school_id = st.school_id
        INNER JOIN student_applications sa ON st.application_id = sa.application_id
        LEFT JOIN student_strand ss ON st.student_id = ss.student_id
        LEFT JOIN strands str ON ss.strand_id = str.strand_id
        LEFT JOIN section sec ON ss.section_id = sec.section_id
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
        $student = $result->fetch_assoc();
        
        // Format full name
        $fullName = trim($student['first_name'] . ' ' . 
                        ($student['middle_name'] ? $student['middle_name'] . ' ' : '') . 
                        $student['last_name'] . 
                        ($student['suffix'] ? ' ' . $student['suffix'] : ''));
        
        echo json_encode([
            'success' => true,
            'message' => 'Student information retrieved successfully',
            'data' => [
                'student_id' => (int)$student['student_id'],
                'lrn' => $student['lrn'],
                'first_name' => $student['first_name'],
                'middle_name' => $student['middle_name'],
                'last_name' => $student['last_name'],
                'suffix' => $student['suffix'],
                'full_name' => $fullName,
                'sex' => $student['sex'],
                'birthdate' => $student['birthdate'],
                'birthplace' => $student['birthplace'],
                'contact_number' => $student['contact_number'],
                'email' => $student['email'],
                'address' => $student['address'],
                'father_guardian_name' => $student['father_guardian_name'],
                'father_guardian_contact' => $student['father_guardian_contact'],
                'mother_guardian_name' => $student['mother_guardian_name'],
                'mother_guardian_contact' => $student['mother_guardian_contact'],
                'strand_id' => $student['strand_id'] ? (int)$student['strand_id'] : null,
                'strand_name' => $student['strand_name'],
                'strand_code' => $student['strand_code'],
                'grade_level' => $student['grade_level'] ? (int)$student['grade_level'] : null,
                'section_id' => $student['section_id'] ? (int)$student['section_id'] : null,
                'section_name' => $student['section_name'],
                'school_year' => $student['school_year'],
                'enlistment_status' => $student['enlistment_status'],
                'username' => $student['username'],
                'account_status' => $student['account_status']
            ]
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Student information not found for user_id: ' . $user_id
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