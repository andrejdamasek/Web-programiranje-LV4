<?php
$conn = new mysqli("localhost", "root", "", "videoteka", 3306);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$conn->set_charset('utf8mb4');

$conn->query(
    "CREATE TABLE IF NOT EXISTS korisnici (
        id INT AUTO_INCREMENT PRIMARY KEY,
        korisnicko_ime VARCHAR(100) NOT NULL UNIQUE,
        email VARCHAR(255) NOT NULL UNIQUE,
        lozinka VARCHAR(255) NOT NULL,
        uloga ENUM('user','admin') DEFAULT 'user'
    )"
);

$col_check = $conn->query("SHOW COLUMNS FROM korisnici LIKE 'email'");
if (!$col_check || $col_check->num_rows === 0) {
    $conn->query("ALTER TABLE korisnici ADD COLUMN email VARCHAR(255) DEFAULT ''");
    $conn->query("UPDATE korisnici SET email = CONCAT('user_', id, '@filmshare.local') WHERE email = ''");
    $conn->query("ALTER TABLE korisnici MODIFY COLUMN email VARCHAR(255) NOT NULL UNIQUE");
}

$col_check = $conn->query("SHOW COLUMNS FROM korisnici LIKE 'uloga'");
if (!$col_check || $col_check->num_rows === 0) {
    $conn->query("ALTER TABLE korisnici ADD COLUMN uloga ENUM('user','admin') DEFAULT 'user'");
}

$conn->query(
    "CREATE TABLE IF NOT EXISTS posudbe (
        id INT AUTO_INCREMENT PRIMARY KEY,
        korisnik_id INT NOT NULL,
        broj_stavki INT NOT NULL DEFAULT 0,
        datum_posudbe TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (korisnik_id) REFERENCES korisnici(id) ON DELETE CASCADE
    )"
);

$conn->query(
    "CREATE TABLE IF NOT EXISTS posudba_stavke (
        id INT AUTO_INCREMENT PRIMARY KEY,
        posudba_id INT NOT NULL,
        naslov VARCHAR(255) NOT NULL,
        zanr VARCHAR(120) NOT NULL,
        godina INT NOT NULL,
        trajanje INT NOT NULL,
        ocjena FLOAT,
        FOREIGN KEY (posudba_id) REFERENCES posudbe(id) ON DELETE CASCADE
    )"
);

$conn->query(
    "CREATE TABLE IF NOT EXISTS filmovi (
        id INT AUTO_INCREMENT PRIMARY KEY,
        naslov VARCHAR(255) NOT NULL,
        godina INT NOT NULL,
        zanr VARCHAR(100) NOT NULL,
        trajanje INT NOT NULL,
        ocjena FLOAT,
        reziser VARCHAR(255),
        zemlja VARCHAR(100)
    )"
);

$conn->query(
    "CREATE TABLE IF NOT EXISTS zeljeni_filmovi (
        id INT AUTO_INCREMENT PRIMARY KEY,
        korisnik_id INT NOT NULL,
        film_id INT NOT NULL,
        dodano_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(korisnik_id, film_id),
        FOREIGN KEY (korisnik_id) REFERENCES korisnici(id) ON DELETE CASCADE,
        FOREIGN KEY (film_id) REFERENCES filmovi(id) ON DELETE CASCADE
    )"
);

$check = $conn->query("SELECT id FROM korisnici WHERE korisnicko_ime = 'admin' LIMIT 1");
if (!$check || $check->num_rows === 0) {
    $admin_pass = password_hash('password', PASSWORD_BCRYPT);
    $stmt = $conn->prepare("INSERT INTO korisnici (korisnicko_ime, email, lozinka, uloga) VALUES (?, ?, ?, ?)");
    if ($stmt) {
        $admin_user = 'admin';
        $admin_email = 'admin@filmshare.local';
        $admin_role = 'admin';
        $stmt->bind_param('ssss', $admin_user, $admin_email, $admin_pass, $admin_role);
        $stmt->execute();
    }
}

// Table for images (slike)
$conn->query(
    "CREATE TABLE IF NOT EXISTS slike (
        id INT AUTO_INCREMENT PRIMARY KEY,
        naziv_datoteke VARCHAR(255) NOT NULL UNIQUE,
        opis TEXT DEFAULT '',
        putanja VARCHAR(255) NOT NULL,
        izvor ENUM('lokalno','api') DEFAULT 'lokalno'
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

// Remove stale lokalno image rows that are no longer present in public/images.
$localImageDir = __DIR__ . '/../public/images';
$localFiles = [];
if (is_dir($localImageDir)) {
    foreach (scandir($localImageDir) as $file) {
        if (!in_array($file, ['.', '..']) && preg_match('/\.(jpe?g|png|gif)$/i', $file)) {
            $localFiles[] = $conn->real_escape_string($file);
        }
    }
}

if (count($localFiles) > 0) {
    $inList = "'" . implode("','", $localFiles) . "'";
    $conn->query("DELETE FROM slike WHERE izvor = 'lokalno' AND naziv_datoteke NOT IN ($inList)");
} else {
    $conn->query("DELETE FROM slike WHERE izvor = 'lokalno'");
}

// Deduplicate any remaining duplicate image rows.
$conn->query(
    "UPDATE ocjene o
     JOIN slike s ON o.id_slika = s.id
     JOIN (
        SELECT MIN(id) AS keep_id, naziv_datoteke, putanja
        FROM slike
        GROUP BY naziv_datoteke, putanja
        HAVING COUNT(*) > 1
     ) dup ON s.naziv_datoteke = dup.naziv_datoteke AND s.putanja = dup.putanja
     SET o.id_slika = dup.keep_id
     WHERE s.id <> dup.keep_id"
);

$conn->query(
    "DELETE s FROM slike s
     JOIN (
        SELECT MIN(id) AS keep_id, naziv_datoteke, putanja
        FROM slike
        GROUP BY naziv_datoteke, putanja
        HAVING COUNT(*) > 1
     ) dup ON s.naziv_datoteke = dup.naziv_datoteke AND s.putanja = dup.putanja
     WHERE s.id <> dup.keep_id"
);

$indexCheck = $conn->query("SHOW INDEX FROM slike WHERE Key_name = 'uniq_naziv_datoteke'");
if (!$indexCheck || $indexCheck->num_rows === 0) {
    $conn->query("ALTER TABLE slike ADD UNIQUE KEY uniq_naziv_datoteke (naziv_datoteke)");
}

// Table for ratings (ocjene)
$conn->query(
    "CREATE TABLE IF NOT EXISTS ocjene (
        id INT AUTO_INCREMENT PRIMARY KEY,
        id_korisnik INT NOT NULL,
        id_slika INT NOT NULL,
        ocjena TINYINT NOT NULL CHECK (ocjena >= 1 AND ocjena <= 5),
        vrijeme_ocjene TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_korisnik_slika (id_korisnik, id_slika),
        FOREIGN KEY (id_korisnik) REFERENCES korisnici(id) ON DELETE CASCADE,
        FOREIGN KEY (id_slika) REFERENCES slike(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);
?>