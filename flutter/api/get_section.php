<?php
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
$strand_id   = $_GET['strand_id'] ?? '';

if (!$grade_level || !$strand_id) {
    echo json_encode([]);
    exit;
}

try {
    // Get all sections for this grade and strand, ordered alphabetically
    $stmt = $connection->prepare("
        SELECT section_id, section_name
        FROM section
        WHERE grade_level = ? AND strand_id = ?
        ORDER BY section_name ASC
    ");
    
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $connection->error);
    }

    $stmt->bind_param("si", $grade_level, $strand_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $available_section = null;

    while ($row = $result->fetch_assoc()) {
        $sec_id = (int)$row['section_id'];
        
        // Count students in this section
        $countStmt = $connection->prepare("
            SELECT COUNT(*) as student_count
            FROM student_strand
            WHERE section_id = ?
        ");
        $countStmt->bind_param("i", $sec_id);
        $countStmt->execute();
        $countResult = $countStmt->get_result();
        $countRow = $countResult->fetch_assoc();
        $countStmt->close();

        // Check if section has available slots (less than 50 students)
        if ($countRow['student_count'] < 50) {
            $available_section = [
                'section_id' => $sec_id,
                'section_name' => $row['section_name']
            ];
            break;
        }
    }
    $stmt->close();

    if ($available_section) {
        echo json_encode([$available_section]);
    } else {
        echo json_encode([]);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}

$connection->close();