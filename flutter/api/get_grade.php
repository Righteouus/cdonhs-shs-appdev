<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

include __DIR__ . '/Connection.php';

$student_id = isset($_GET['student_id']) ? (int)$_GET['student_id'] : null;
$school_year = isset($_GET['school_year']) ? $_GET['school_year'] : null;

if (!$student_id) {
    echo json_encode(['success' => false, 'message' => 'Missing student ID.']);
    exit;
}

try {
    // Get available school years for this student
    $stmtYears = $connection->prepare("
        SELECT DISTINCT ss.school_year
        FROM student_subjects ss
        WHERE ss.student_id = ?
        ORDER BY ss.school_year DESC
    ");
    $stmtYears->bind_param("i", $student_id);
    $stmtYears->execute();
    $yearsResult = $stmtYears->get_result();
    $schoolYears = [];
    while ($row = $yearsResult->fetch_assoc()) {
        $schoolYears[] = $row['school_year'];
    }
    $stmtYears->close();

    // Use provided school_year or default to latest
    if (!$school_year && !empty($schoolYears)) {
        $school_year = $schoolYears[0];
    }

    if (!$school_year) {
        echo json_encode([
            'success' => true,
            'school_years' => [],
            'grades' => [],
            'message' => 'No grades available.'
        ]);
        exit;
    }

    // Get grades joined with subject name, grouped by quarter
    $stmtGrades = $connection->prepare("
        SELECT 
            ge.entry_id,
            ge.subject_id,
            sub.subject_name,
            ge.quarter,
            ge.grade,
            ge.grade_status,
            ge.section_id
        FROM grade_entry ge
        INNER JOIN subject sub ON ge.subject_id = sub.subject_id
        INNER JOIN student_subjects ss ON ge.subject_id = ss.subject_id 
            AND ss.student_id = ge.student_id
            AND ss.school_year = ?
        WHERE ge.student_id = ?
            AND ge.grade_status = 'Approved'
        ORDER BY ge.quarter ASC, sub.subject_name ASC
    ");
    $stmtGrades->bind_param("si", $school_year, $student_id);
    $stmtGrades->execute();
    $gradesResult = $stmtGrades->get_result();

    // Group by quarter
    $gradesByQuarter = [];
    while ($row = $gradesResult->fetch_assoc()) {
        $quarter = (int)$row['quarter'];
        if (!isset($gradesByQuarter[$quarter])) {
            $gradesByQuarter[$quarter] = [];
        }
        $gradesByQuarter[$quarter][] = [
            'subject_id'   => (int)$row['subject_id'],
            'subject_name' => $row['subject_name'],
            'grade'        => (float)$row['grade'],
            'grade_status' => $row['grade_status'],
        ];
    }
    $stmtGrades->close();

    // Build quarters array
    $quarters = [];
    foreach ($gradesByQuarter as $quarterNum => $subjects) {
        $quarters[] = [
            'quarter'  => $quarterNum,
            'subjects' => $subjects,
        ];
    }

    // Compute general average across all approved grades
    $allGrades = array_merge(...array_column($quarters, 'subjects') ?: [[]]);
    $generalAverage = null;
    if (!empty($allGrades)) {
        $total = array_sum(array_column($allGrades, 'grade'));
        $generalAverage = round($total / count($allGrades), 2);
    }

    echo json_encode([
        'success'         => true,
        'school_year'     => $school_year,
        'school_years'    => $schoolYears,
        'quarters'        => $quarters,
        'general_average' => $generalAverage,
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}

if (isset($connection)) $connection->close();