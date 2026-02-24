<?php
session_start();
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

include __DIR__ . '/Connection.php';

$grade_level = $_GET['grade_level'] ?? '';
$strand_id   = isset($_GET['strand_id']) ? (int)$_GET['strand_id'] : null;
$student_id  = isset($_GET['student_id']) ? (int)$_GET['student_id'] : null;
$school_id   = isset($_GET['school_id']) ? (int)$_GET['school_id'] : null;

if (!$grade_level || !$strand_id) {
    echo json_encode([
        'success' => false,
        'message' => 'Missing grade level or strand',
        'subjects' => []
    ]);     
    exit;
}

try {
    if (!$student_id && $school_id) {
        $stmtStudent = $connection->prepare(
            "SELECT student_id FROM students WHERE school_id = ?"
        );
        $stmtStudent->bind_param("i", $school_id);
        $stmtStudent->execute();
        $resultStudent = $stmtStudent->get_result();
        $studentRow = $resultStudent->fetch_assoc();
        $stmtStudent->close();

        if ($studentRow) {
            $student_id = (int)$studentRow['student_id'];
        }
    }

    // Get all subjects for the grade and strand
    $stmt = $connection->prepare("
        SELECT subject_id, subject_name, subject_order
        FROM subject
        WHERE grade_level = ? AND strand_id = ?
        ORDER BY subject_order ASC, subject_name ASC
    ");
    
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $connection->error);
    }
    
    $stmt->bind_param("si", $grade_level, $strand_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $subjects = [];
    while ($row = $result->fetch_assoc()) {
        $subjects[] = [
            'subject_id' => (int)$row['subject_id'],
            'subject_name' => $row['subject_name'],
            'subject_order' => (int)$row['subject_order']
        ];
    }
    $stmt->close();

    // Get current school year
    $month = date('n');
    $year = date('Y');
    $current_sy = ($month >= 6) ? $year . '-' . ($year + 1) : ($year - 1) . '-' . $year;

    // Get enrolled subjects if student exists
    $enrolled_subjects = [];
    if ($student_id) {
        $stmtEnrolled = $connection->prepare("
            SELECT subject_id 
            FROM student_subjects 
            WHERE student_id = ? AND school_year = ?
        ");
        $stmtEnrolled->bind_param("is", $student_id, $current_sy);
        $stmtEnrolled->execute();
        $enrolledResult = $stmtEnrolled->get_result();

        while ($row = $enrolledResult->fetch_assoc()) {
            $enrolled_subjects[] = (int)$row['subject_id'];
        }
        $stmtEnrolled->close();
    }

    // Mark enrolled subjects
    foreach ($subjects as &$subj) {
        $subj['enrolled'] = in_array($subj['subject_id'], $enrolled_subjects);
    }

    echo json_encode([
        'success' => true,
        'message' => 'Subjects loaded successfully',
        'subjects' => $subjects
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
        'subjects' => []
    ]);
}

$connection->close();