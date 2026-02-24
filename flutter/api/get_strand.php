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

try {
    $stmt = $connection->prepare("
        SELECT strand_id, strand_name 
        FROM strands 
        ORDER BY strand_name ASC
    ");
    
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $connection->error);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();

    $strands = [];
    while ($row = $result->fetch_assoc()) {
        $strands[] = [
            'strand_id' => (int)$row['strand_id'],
            'strand_name' => $row['strand_name']
        ];
    }
    $stmt->close();

    echo json_encode($strands);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'error' => $e->getMessage()
    ]);
}

$connection->close();