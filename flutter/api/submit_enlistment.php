<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

include __DIR__ . '/Connection.php';

$input = json_decode(file_get_contents('php://input'), true);

$student_id = isset($input['student_id']) ? (int)$input['student_id'] : null;

if (!$student_id) {
    echo json_encode(['success' => false, 'message' => 'Missing student ID.']);
    exit;
}

// Define school_year BEFORE using it
$month = date('n');
$year = date('Y');
$school_year = ($month >= 6) ? $year . '-' . ($year + 1) : ($year - 1) . '-' . $year;

// Check if student already enlisted this school year
$stmtEnlisted = $connection->prepare("
    SELECT COUNT(*) as count 
    FROM student_subjects 
    WHERE student_id = ? AND school_year = ?
");
$stmtEnlisted->bind_param("is", $student_id, $school_year);
$stmtEnlisted->execute();
$enlisted = $stmtEnlisted->get_result()->fetch_assoc();
$stmtEnlisted->close();

// ✅ Check enlistment_status - allow re-enlistment if Rejected
$stmtStatus = $connection->prepare("
    SELECT enlistment_status FROM students WHERE student_id = ?
");
$stmtStatus->bind_param("i", $student_id);
$stmtStatus->execute();
$statusRow = $stmtStatus->get_result()->fetch_assoc();
$stmtStatus->close();

$isRejected = $statusRow && $statusRow['enlistment_status'] === 'Rejected';

if ($enlisted['count'] > 0 && !$isRejected) {
    echo json_encode([
        'success' => false,
        'message' => 'You have already completed your enlistment for this school year.'
    ]);
    exit;
}

// ✅ If re-enlisting after rejection, delete old subjects first
if ($isRejected) {
    $stmtDeleteOld = $connection->prepare("
        DELETE FROM student_subjects WHERE student_id = ? AND school_year = ?
    ");
    $stmtDeleteOld->bind_param("is", $student_id, $school_year);
    $stmtDeleteOld->execute();
    $stmtDeleteOld->close();
}

try {
    $grade_level = isset($input['grade_level']) ? (int)$input['grade_level'] : null;
    $strand_id   = isset($input['strand_id'])   ? (int)$input['strand_id']   : null;
    $section_id  = isset($input['section_id'])  ? (int)$input['section_id']  : null;
    $subjects    = isset($input['subjects']) && is_array($input['subjects']) ? $input['subjects'] : [];

    if (!$grade_level || !$strand_id || !$section_id || empty($subjects)) {
        echo json_encode(['success' => false, 'message' => 'Missing required data.']);
        exit;
    }

    $enlistment_status = 'Pending';

    $connection->begin_transaction();

    // 1. Check current enrollment
    $stmtCheck = $connection->prepare("
        SELECT strand_id, grade_level, section_id
        FROM student_strand
        WHERE student_id = ?
        ORDER BY grade_level DESC
        LIMIT 1
    ");
    $stmtCheck->bind_param("i", $student_id);
    $stmtCheck->execute();
    $current = $stmtCheck->get_result()->fetch_assoc();
    $stmtCheck->close();

    if ($current) {
        $current_grade   = (int)$current['grade_level'];
        $current_strand  = (int)$current['strand_id'];
        $current_section = (int)$current['section_id'];

        if ($current_grade < $grade_level && $current_strand == $strand_id) {
            // Promotion
            $stmtUpdate = $connection->prepare("
                UPDATE student_strand SET grade_level = ?, section_id = ?
                WHERE student_id = ? AND strand_id = ?
            ");
            $stmtUpdate->bind_param("iiii", $grade_level, $section_id, $student_id, $strand_id);
            $stmtUpdate->execute();
            $stmtUpdate->close();

        } elseif ($current_strand != $strand_id) {
            // Strand change - archive old
            $stmtArchive = $connection->prepare("
                INSERT INTO archived_student_strand (student_id, strand_id, grade_level, section_id, reason)
                VALUES (?, ?, ?, ?, 'MANUAL')
            ");
            $stmtArchive->bind_param("iiii", $student_id, $current_strand, $current_grade, $current_section);
            $stmtArchive->execute();
            $stmtArchive->close();

            $stmtDelete = $connection->prepare("DELETE FROM student_strand WHERE student_id = ? AND strand_id = ?");
            $stmtDelete->bind_param("ii", $student_id, $current_strand);
            $stmtDelete->execute();
            $stmtDelete->close();

            $stmtInsert = $connection->prepare("
                INSERT INTO student_strand (student_id, strand_id, grade_level, section_id) VALUES (?, ?, ?, ?)
            ");
            $stmtInsert->bind_param("iiii", $student_id, $strand_id, $grade_level, $section_id);
            $stmtInsert->execute();
            $stmtInsert->close();

        } else {
            // Same grade & strand, update section
            $stmtUpdate = $connection->prepare("
                UPDATE student_strand SET section_id = ? WHERE student_id = ? AND strand_id = ?
            ");
            $stmtUpdate->bind_param("iii", $section_id, $student_id, $strand_id);
            $stmtUpdate->execute();
            $stmtUpdate->close();
        }

    } else {
        // First enrollment
        $stmtInsert = $connection->prepare("
            INSERT INTO student_strand (student_id, strand_id, grade_level, section_id) VALUES (?, ?, ?, ?)
        ");
        $stmtInsert->bind_param("iiii", $student_id, $strand_id, $grade_level, $section_id);
        $stmtInsert->execute();
        $stmtInsert->close();
    }

    // 2. Insert subject enrollments
    $stmtSubj = $connection->prepare("
        INSERT INTO student_subjects (student_id, subject_id, school_year, status)
        VALUES (?, ?, ?, 'Enrolled')
    ");
    foreach ($subjects as $subject_id) {
        $subject_id = (int)$subject_id;
        $stmtSubj->bind_param("iis", $student_id, $subject_id, $school_year);
        $stmtSubj->execute();
    }
    $stmtSubj->close();

    // 3. Update enlistment status
    $stmtStatus = $connection->prepare("UPDATE students SET enlistment_status = ? WHERE student_id = ?");
    $stmtStatus->bind_param("si", $enlistment_status, $student_id);
    $stmtStatus->execute();
    $stmtStatus->close();

    $connection->commit();

    echo json_encode([
        'success'     => true,
        'message'     => 'Enlistment submitted successfully!',
        'status'      => $enlistment_status,
        'student_id'  => $student_id,
        'school_year' => $school_year
    ]);

} catch (Exception $e) {
    if (isset($connection)) $connection->rollback();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}

if (isset($connection)) $connection->close();