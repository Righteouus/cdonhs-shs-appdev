<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit(0);

include __DIR__ . '/Connection.php';

$teacher_id = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : null;

if (!$teacher_id) {
    echo json_encode(['success' => false, 'message' => 'Missing teacher ID.']);
    exit;
}

try {
    // Get advisory sections for this teacher
    $stmtAdvisory = $connection->prepare("
        SELECT 
            ta.teacher_advisory_id,
            ta.section_id,
            ta.grade_level,
            ta.strand_id,
            sec.section_name,
            str.strand_name,
            str.strand_code
        FROM teacher_advisory ta
        INNER JOIN section sec ON ta.section_id = sec.section_id
        LEFT JOIN strands str ON ta.strand_id = str.strand_id
        WHERE ta.teacher_id = ?
        ORDER BY ta.grade_level ASC, sec.section_name ASC
    ");
    $stmtAdvisory->bind_param("i", $teacher_id);
    $stmtAdvisory->execute();
    $advisoryResult = $stmtAdvisory->get_result();
    $sections = [];
    while ($row = $advisoryResult->fetch_assoc()) {
        $sections[] = $row;
    }
    $stmtAdvisory->close();

    if (empty($sections)) {
        echo json_encode([
            'success'        => true,
            'sections'       => [],
            'total_sections' => 0,
            'total_students' => 0,
            'message'        => 'No advisory classes found.',
        ]);
        exit;
    }

    $result = [];
    foreach ($sections as $section) {
        $section_id  = (int)$section['section_id'];
        $grade_level = (int)$section['grade_level'];

        // Get students in this section
        $stmtStudents = $connection->prepare("
            SELECT 
                st.student_id,
                st.enlistment_status,
                sa.first_name,
                sa.middle_name,
                sa.last_name,
                sa.suffix,
                sa.lrn,
                sa.sex
            FROM student_strand ss
            INNER JOIN students st ON ss.student_id = st.student_id
            INNER JOIN student_applications sa ON st.application_id = sa.application_id
            WHERE ss.section_id = ? AND ss.grade_level = ?
            ORDER BY sa.last_name ASC, sa.first_name ASC
        ");
        $stmtStudents->bind_param("ii", $section_id, $grade_level);
        $stmtStudents->execute();
        $studentsResult = $stmtStudents->get_result();
        $students = [];
        while ($srow = $studentsResult->fetch_assoc()) {
            $suffix   = !empty($srow['suffix']) ? ' ' . $srow['suffix'] : '';
            $middle   = !empty($srow['middle_name']) ? ' ' . substr($srow['middle_name'], 0, 1) . '.' : '';
            $fullName = $srow['last_name'] . ', ' . $srow['first_name'] . $middle . $suffix;
            $students[] = [
                'student_id'        => (int)$srow['student_id'],
                'full_name'         => $fullName,
                'lrn'               => $srow['lrn'] ?? 'N/A',
                'sex'               => $srow['sex'] ?? 'N/A',
                'enlistment_status' => $srow['enlistment_status'] ?? 'N/A',
            ];
        }
        $stmtStudents->close();

        $result[] = [
            'advisory_id'   => (int)$section['teacher_advisory_id'],
            'section_id'    => $section_id,
            'section_name'  => $section['section_name'],
            'grade_level'   => $grade_level,
            'strand_name'   => $section['strand_name'] ?? 'N/A',
            'strand_code'   => $section['strand_code'] ?? 'N/A',
            'student_count' => count($students),
            'students'      => $students,
        ];
    }

    echo json_encode([
        'success'        => true,
        'sections'       => $result,
        'total_sections' => count($result),
        'total_students' => array_sum(array_column($result, 'student_count')),
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}

if (isset($connection)) $connection->close();