<?php
session_start();
require_once '../includes/auth.php';
require_once '../includes/db.php';

$isLoggedIn = isLoggedIn();
$userId = currentUserId();
$message = '';
$messageType = 'success';

$imgDir = __DIR__ . '/images';
if (is_dir($imgDir)) {
    $files = array_values(array_filter(scandir($imgDir), function ($f) {
        return !in_array($f, ['.', '..']) && preg_match('/\.(jpe?g|png|gif)$/i', $f);
    }));

    $ins = $conn->prepare("INSERT IGNORE INTO slike (naziv_datoteke, putanja, izvor) VALUES (?, ?, 'lokalno')");
    if ($ins) {
        foreach ($files as $f) {
            $p = 'images/' . $f;
            $ins->bind_param('ss', $f, $p);
            $ins->execute();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isLoggedIn) {
        header('Location: login.php?redirect=slike.php');
        exit;
    }

    $slikaId = isset($_POST['slika_id']) ? (int) $_POST['slika_id'] : 0;
    $ocjena = isset($_POST['ocjena']) ? (int) $_POST['ocjena'] : 0;

    if ($slikaId <= 0 || $ocjena < 1 || $ocjena > 5) {
        $message = 'Nevažeća ocjena. Odaberite vrijednost između 1 i 5.';
        $messageType = 'error';
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO ocjene (id_korisnik, id_slika, ocjena) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE ocjena = VALUES(ocjena), vrijeme_ocjene = CURRENT_TIMESTAMP"
        );
        if ($stmt) {
            $stmt->bind_param('iii', $userId, $slikaId, $ocjena);
            if ($stmt->execute()) {
                $message = 'Ocjena je spremljena.';
            } else {
                $message = 'Greška prilikom spremanja ocjene: ' . htmlspecialchars($stmt->error);
                $messageType = 'error';
            }
        } else {
            $message = 'Greška u pripremi SQL upita: ' . htmlspecialchars($conn->error);
            $messageType = 'error';
        }
    }
}

$query = "SELECT s.id, s.naziv_datoteke, s.putanja, COALESCE(s.opis, '') AS opis,
                 COALESCE(ROUND(AVG(o.ocjena), 1), 0) AS avg_ocjena,
                 COUNT(o.id) AS broj_ocjena,
                 (SELECT ocjena FROM ocjene WHERE id_slika = s.id AND id_korisnik = ? LIMIT 1) AS moja_ocjena
          FROM slike s
          LEFT JOIN ocjene o ON o.id_slika = s.id
          GROUP BY s.id, s.naziv_datoteke, s.putanja, s.opis
          ORDER BY s.id ASC";

$stmt = $conn->prepare($query);
$images = [];
if ($stmt) {
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $images = $result->fetch_all(MYSQLI_ASSOC);
}

function renderStars(float $rating): string {
    $rounded = round($rating);
    $stars = '';
    for ($i = 1; $i <= 5; $i++) {
        $stars .= $i <= $rounded ? '<span class="star active">★</span>' : '<span class="star">★</span>';
    }
    return $stars;
}
?>
<!DOCTYPE html>
<html lang="hr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Galerija slika | FilmShare</title>
    <link rel="stylesheet" href="styles/style.css?v=2">
    <link rel="stylesheet" href="styles/slike.css?v=2">
</head>
<body>
<header class="site-header">
    <div class="header-inner">
        <div class="logo"><h1>FilmShare</h1></div>
        <a href="index.php" class="cta-btn">Početna</a>
    </div>
</header>
<nav class="main-nav">
    <ul class="nav-menu">
        <li><a href="index.php">Početna</a></li>
        <li><a href="index.php#katalog">Katalog</a></li>
        <li><a href="moji_zeljeni_filmovi.php">Moji željeni filmovi</a></li>
        <li><a href="kosarica.php">Košarica</a></li>
        <li><a href="slike.php" class="active">Slike</a></li>
        <li><a href="pages/grafikon.php">Statistika</a></li>
        <li><a href="<?php echo htmlspecialchars($isLoggedIn ? 'logout.php' : 'login.php'); ?>"><?php echo htmlspecialchars($isLoggedIn ? 'Odjavi se (' . currentUsername() . ')' : 'Prijava'); ?></a></li>
    </ul>
</nav>
<main class="content-grid">
    <section class="main-content" style="grid-column: 1 / -1;">
        <h2>Galerija slika</h2>
        

        <?php if ($message): ?>
            <div class="alert <?php echo $messageType === 'error' ? 'error' : 'success'; ?>" style="margin-bottom: 24px;">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <?php if (!$isLoggedIn): ?>
            <div class="alert error" style="margin-bottom: 24px;">
                Ocjenjivanje slika dostupno je samo prijavljenim korisnicima.
                <a href="login.php?redirect=slike.php" style="color: var(--color-accent); text-decoration: underline;">Prijavite se</a> kako biste mogli ocijeniti.
            </div>
        <?php endif; ?>

        <div class="galerija">
            <?php if (count($images) === 0): ?>
                <p>Nema dostupnih slika u galeriji.</p>
            <?php endif; ?>

            <?php foreach ($images as $image): ?>
                <article class="gallery-item">
                    <img src="<?php echo htmlspecialchars($image['putanja']); ?>" alt="Slika <?php echo htmlspecialchars($image['naziv_datoteke'] ?? ''); ?>">
                    <div class="image-meta">
                        <div class="rating-summary">
                            <div class="rating-value"><?php echo number_format((float) $image['avg_ocjena'], 1); ?>/5</div>
                            <div class="rating-stars static">
                                <?php echo renderStars((float) $image['avg_ocjena']); ?>
                            </div>
                            <div class="rating-count"><?php echo intval($image['broj_ocjena']); ?> ocjena</div>
                        </div>
                        <?php if ($isLoggedIn): ?>
                            <form method="POST" class="rating-form">
                                <input type="hidden" name="slika_id" value="<?php echo intval($image['id']); ?>">
                                <fieldset <?php echo $isLoggedIn ? '' : 'disabled'; ?> class="rating-fieldset">
                                    <legend>Ocijeni ovu sliku</legend>
                                    <div class="star-rating">
                                        <?php for ($i = 5; $i >= 1; $i--): ?>
                                            <input type="radio" id="rating-<?php echo $image['id']; ?>-<?php echo $i; ?>" name="ocjena" value="<?php echo $i; ?>" <?php echo ((int)$image['moja_ocjena'] === $i ? 'checked' : ''); ?>>
                                            <label for="rating-<?php echo $image['id']; ?>-<?php echo $i; ?>">★</label>
                                        <?php endfor; ?>
                                    </div>
                                    <button type="submit" class="cta-btn btn-submit-rating">Spremi ocjenu</button>
                                </fieldset>
                            </form>
                        <?php else: ?>
                            <div class="rating-blocked">Prijavite se da biste ocijenili.</div>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
</main>
<footer class="site-footer">
    <p>FilmShare — Premium Arhiva Filmskih Klasika</p>
    <p style="font-size: 0.75rem;">Projekt iz Web Programiranja 2025/2026. Sva prava pridržana.</p>
</footer>
</body>
</html>
