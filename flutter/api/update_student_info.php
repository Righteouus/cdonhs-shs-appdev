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
    if (!isset($input['student_id'])) {
        echo json_encode([
            'success' => false,
            'message' => 'Student ID is required'
        ]);
        exit();
    }
    
    $student_id = $input['student_id'];
    
    // IMPORTANT: First, get application_id from students table using student_id
    $stmt = $connection->prepare("SELECT application_id FROM students WHERE student_id = ?");
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode([
            'success' => false,
            'message' => 'Student not found'
        ]);
        exit();
    }
    
    $row = $result->fetch_assoc();
    $application_id = $row['application_id'];
    $stmt->close();
    
    // Now update student_applications table using application_id
    $updateFields = [];
    $params = [];
    $types = '';
    
    // Personal Information
    if (isset($input['first_name'])) {
        $updateFields[] = "first_name = ?";
        $params[] = $input['first_name'];
        $types .= 's';
    }
    if (isset($input['middle_name'])) {
        $updateFields[] = "middle_name = ?";
        $params[] = $input['middle_name'];
        $types .= 's';
    }
    if (isset($input['last_name'])) {
        $updateFields[] = "last_name = ?";
        $params[] = $input['last_name'];
        $types .= 's';
    }
    if (isset($input['suffix'])) {
        $updateFields[] = "extension_name = ?";
        $params[] = $input['suffix'];
        $types .= 's';
    }
    if (isset($input['sex'])) {
        $updateFields[] = "gender = ?";
        $params[] = $input['sex'];
        $types .= 's';
    }
    if (isset($input['birthdate'])) {
        $updateFields[] = "date_of_birth = ?";
        $params[] = $input['birthdate'];
        $types .= 's';
    }
    
    // Contact Information
    if (isset($input['contact_number'])) {
        $updateFields[] = "contact_number = ?";
        $params[] = $input['contact_number'];
        $types .= 's';
    }
    if (isset($input['email'])) {
        $updateFields[] = "email = ?";
        $params[] = $input['email'];
        $types .= 's';
    }
    if (isset($input['house_number_street'])) {
        $updateFields[] = "house_number_street = ?";
        $params[] = $input['house_number_street'];
        $types .= 's';
    }
    if (isset($input['barangay'])) {
        $updateFields[] = "barangay = ?";
        $params[] = $input['barangay'];
        $types .= 's';
    }
    if (isset($input['city_municipality'])) {
        $updateFields[] = "city_municipality = ?";
        $params[] = $input['city_municipality'];
        $types .= 's';
    }
    if (isset($input['province'])) {
        $updateFields[] = "province = ?";
        $params[] = $input['province'];
        $types .= 's';
    }
    
    // Guardian Information
    if (isset($input['father_guardian_name'])) {
        $updateFields[] = "father_guardian_name = ?";
        $params[] = $input['father_guardian_name'];
        $types .= 's';
    }
    if (isset($input['father_guardian_contact'])) {
        $updateFields[] = "father_guardian_contact = ?";
        $params[] = $input['father_guardian_contact'];
        $types .= 's';
    }
    if (isset($input['mother_guardian_name'])) {
        $updateFields[] = "mother_guardian_name = ?";
        $params[] = $input['mother_guardian_name'];
        $types .= 's';
    }
    if (isset($input['mother_guardian_contact'])) {
        $updateFields[] = "mother_guardian_contact = ?";
        $params[] = $input['mother_guardian_contact'];
        $types .= 's';
    }
    
    if (empty($updateFields)) {
        echo json_encode([
            'success' => false,
            'message' => 'No fields to update'
        ]);
        exit();
    }
    
    // Add application_id to params
    $params[] = $application_id;
    $types .= 'i';
    
    // Build and execute update query on student_applications table
    $sql = "UPDATE student_applications SET " . implode(', ', $updateFields) . " WHERE application_id = ?";
    $stmt = $connection->prepare($sql);
    
    if (!$stmt) {
        echo json_encode([
            'success' => false,
            'message' => 'Database error: ' . $connection->error
        ]);
        exit();
    }
    
    $stmt->bind_param($types, ...$params);
    
    if ($stmt->execute()) {
        echo json_encode([
            'success' => true,
            'message' => 'Profile updated successfully',
            'debug' => [
                'student_id' => $student_id,
                'application_id' => $application_id,
                'rows_affected' => $stmt->affected_rows
            ]
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Failed to update profile: ' . $stmt->error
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