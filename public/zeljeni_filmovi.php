<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

function film_key_from_data(array $film): string {
    $naslov = trim((string) ($film['naslov'] ?? ''));
    $godina = (int) ($film['godina'] ?? 0);
    return $naslov . '-' . $godina;
}

function get_or_create_film_id(mysqli $conn, array $film): int {
    $naslov = trim((string) ($film['naslov'] ?? ''));
    $zanr = trim((string) ($film['zanr'] ?? 'Nepoznato'));
    $godina = (int) ($film['godina'] ?? 0);
    $trajanje = (int) ($film['trajanje'] ?? 0);
    $ocjena = (float) ($film['ocjena'] ?? 0);

    if ($naslov === '' || $godina <= 0) {
        return 0;
    }

    $stmt = $conn->prepare('SELECT id FROM filmovi WHERE naslov = ? AND godina = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('si', $naslov, $godina);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if ($row) {
            return (int) $row['id'];
        }
    }

    $insert = $conn->prepare('INSERT INTO filmovi (naslov, zanr, godina, trajanje, ocjena) VALUES (?, ?, ?, ?, ?)');
    if (!$insert) {
        return 0;
    }

    $insert->bind_param('ssiid', $naslov, $zanr, $godina, $trajanje, $ocjena);
    $insert->execute();
    return (int) $conn->insert_id;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax'])) {
    if (!isLoggedIn()) {
        echo json_encode([]);
        exit;
    }

    $uid = currentUserId();
    $stmt = $conn->prepare(
        'SELECT CONCAT(f.naslov, "-", f.godina) AS film_key
         FROM zeljeni_filmovi zf
         INNER JOIN filmovi f ON f.id = zf.film_id
         WHERE zf.korisnik_id = ?'
    );

    if (!$stmt) {
        echo json_encode([]);
        exit;
    }

    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $keys = array_map(static fn($row) => $row['film_key'], $stmt->get_result()->fetch_all(MYSQLI_ASSOC));
    echo json_encode($keys);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isLoggedIn()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'message' => 'Morate biti prijavljeni.']);
        exit;
    }

    $payload = json_decode(file_get_contents('php://input'), true);
    $action = $payload['action'] ?? '';
    $film = $payload['film'] ?? [];
    $userId = currentUserId();

    $filmId = 0;
    if (is_array($film) && isset($film['film_id'])) {
        $filmId = (int) $film['film_id'];
    }

    if (!$filmId && $action !== 'remove') {
        $filmId = get_or_create_film_id($conn, is_array($film) ? $film : []);
    }

    if (!$filmId) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Neispravni podaci o filmu.']);
        exit;
    }

    if ($action === 'add') {
        $stmt = $conn->prepare('INSERT IGNORE INTO zeljeni_filmovi (korisnik_id, film_id) VALUES (?, ?)');
        if (!$stmt) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => 'Ne mogu spremiti željeni film.']);
            exit;
        }

        $stmt->bind_param('ii', $userId, $filmId);
        $stmt->execute();
        echo json_encode(['ok' => true, 'film_key' => film_key_from_data($film)]);
        exit;
    }

    if ($action === 'remove') {
        $stmt = $conn->prepare('DELETE FROM zeljeni_filmovi WHERE korisnik_id = ? AND film_id = ?');
        if (!$stmt) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => 'Ne mogu ukloniti željeni film.']);
            exit;
        }

        $stmt->bind_param('ii', $userId, $filmId);
        $stmt->execute();
        echo json_encode(['ok' => true, 'film_key' => film_key_from_data($film)]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Nepoznata akcija.']);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'message' => 'Method not allowed.']);