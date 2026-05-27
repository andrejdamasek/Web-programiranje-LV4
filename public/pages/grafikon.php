<?php
session_start();
require_once '../../includes/db.php';
require_once '../../includes/auth.php';

$isLoggedIn = isLoggedIn();
$authHref = $isLoggedIn ? '../logout.php' : ('../login.php?redirect=' . urlencode('pages/grafikon.php'));
$authLabel = $isLoggedIn ? 'Odjava' : 'Prijava';
$authSuffix = $isLoggedIn ? ' (' . currentUsername() . ')' : '';

$history = [];
$historyStmt = $conn->prepare(
    'SELECT p.id, p.datum_posudbe, p.broj_stavki,
            GROUP_CONCAT(CONCAT(ps.naslov, " (", ps.godina, ")") ORDER BY ps.id SEPARATOR " | ") AS filmovi
     FROM posudbe p
     LEFT JOIN posudba_stavke ps ON ps.posudba_id = p.id
     WHERE p.korisnik_id = ?
     GROUP BY p.id
     ORDER BY p.datum_posudbe DESC'
);

if ($historyStmt) {
    $uid = currentUserId();
    $historyStmt->bind_param('i', $uid);
    $historyStmt->execute();
    $history = $historyStmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="hr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../styles/style.css?v=2">
    <link rel="stylesheet" href="../styles/grafikon.css?v=2">
    <title>Statistika | FilmShare</title>
</head>
<body>

    <header class="site-header">
        <div class="header-inner">
            <div class="logo"><h1>FilmShare</h1></div>
            <a href="<?php echo htmlspecialchars($authHref); ?>" class="cta-btn" style="margin-bottom: 0; white-space: nowrap;">
                <?php echo htmlspecialchars($authLabel . $authSuffix); ?>
            </a>
        </div>
    </header>

    <nav class="main-nav">
        <ul class="nav-menu">
            <li><a href="../index.php">Početna</a></li>
			<li><a href="#katalog">Katalog</a></li>
            <li><a href="../moji_zeljeni_filmovi.php">Moji željeni filmovi</a></li>
            <li><a href="../kosarica.php">Košarica</a></li>
            <li><a href="grafikon.php">Statistika</a></li>
            <li><a href="../slike.php">Slike</a></li>
			<li><a href="<?php echo htmlspecialchars($authHref); ?>"><?php echo htmlspecialchars($authLabel . $authSuffix); ?></a></li>
        </ul>
    </nav>

    <main style="max-width: var(--max-width); margin: 0 auto; padding: 40px var(--spacing-md); animation: fadeInUp 0.8s ease-out;">

        <section class="histogram-section" style="margin-bottom: 40px;">
            <h3>Povijest posudbi</h3>
            <p style="text-align: center; color: var(--color-text-muted); margin-bottom: 24px;">
                Detaljan pregled svih posudbi koje si do sada potvrdio.
            </p>

            <?php if (empty($history)): ?>
                <p style="text-align: center; color: var(--color-text-muted);">Još nema spremljenih posudbi.</p>
            <?php else: ?>
                <div class="table-container">
                    <table style="width: 100%; border-collapse: collapse; background: var(--color-card); border: 1px solid var(--color-border);">
                        <thead>
                            <tr>
                                <th style="text-align:left;padding:12px;border-bottom:1px solid var(--color-border);">Datum</th>
                                <th style="text-align:left;padding:12px;border-bottom:1px solid var(--color-border);">Broj filmova</th>
                                <th style="text-align:left;padding:12px;border-bottom:1px solid var(--color-border);">Filmovi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($history as $row): ?>
                                <tr>
                                    <td style="padding:12px;border-bottom:1px solid var(--color-border);"><?php echo htmlspecialchars($row['datum_posudbe']); ?></td>
                                    <td style="padding:12px;border-bottom:1px solid var(--color-border);"><?php echo (int) $row['broj_stavki']; ?></td>
                                    <td style="padding:12px;border-bottom:1px solid var(--color-border);"><?php echo htmlspecialchars($row['filmovi'] ?? '-'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
        
        <section class="donut-section">
            <h3>Pregled Ocjena Publike</h3>
            <p style="text-align: center; color: var(--color-text-muted); margin-bottom: 30px;">
                Vizualni prikaz distribucije ocjena u našoj arhivi.
            </p>
            
            <div class="donut-chart"></div>

            <div style="display: flex; justify-content: center; gap: 20px; margin-top: 20px; color: var(--color-text-muted); font-size: 0.9rem;">
                <span style="display: flex; align-items: center; gap: 5px;"><div style="width:12px; height:12px; background:var(--color-accent); border-radius:2px;"></div> Izvrsna (9.0+)</span>
                <span style="display: flex; align-items: center; gap: 5px;"><div style="width:12px; height:12px; background:#6955d9; border-radius:2px;"></div> Odlicna (8.7 - 8.9)</span>
                <span style="display: flex; align-items: center; gap: 5px;"><div style="width:12px; height:12px; background:#1f0373; border-radius:2px;"></div> Dobra (8.5 - 8.6)</span>
            </div>
        </section>

        <section class="histogram-section" style="margin-top: 40px;">
            <h3>Broj filmova po desetljecima</h3>
            
            <div class="bar-chart">


                 <div class="bar-group">
                    <span class="bar-label">1950-e</span>
                    <div class="bar-rail">
                        <div class="bar-fill" style="width: 6.66%;"></div>
                    </div>
                    <span style="color: var(--color-accent); font-weight: bold; width: 30px;">2</span>
                </div>


                 <div class="bar-group">
                    <span class="bar-label">1960-e</span>
                    <div class="bar-rail">
                        <div class="bar-fill" style="width: 3.33%;"></div>
                    </div>
                    <span style="color: var(--color-accent); font-weight: bold; width: 30px;">1</span>
                </div>



                <div class="bar-group">
                    <span class="bar-label">1970-e</span>
                    <div class="bar-rail">
                        <div class="bar-fill" style="width: 9.99%;"></div>
                    </div>
                    <span style="color: var(--color-accent); font-weight: bold; width: 30px;">3</span>
                </div>

                <div class="bar-group">
                    <span class="bar-label">1980-e</span>
                    <div class="bar-rail">
                        <div class="bar-fill" style="width: 3.33%;"></div>
                    </div>
                    <span style="color: var(--color-accent); font-weight: bold; width: 30px;">1</span>
                </div>

                <div class="bar-group">
                    <span class="bar-label">1990-e</span>
                    <div class="bar-rail">
                        <div class="bar-fill" style="width: 46.66%;"></div>
                    </div>
                    <span style="color: var(--color-accent); font-weight: bold; width: 30px;">14</span>
                </div>

                 <div class="bar-group">
                    <span class="bar-label">2000-e</span>
                    <div class="bar-rail">
                        <div class="bar-fill" style="width: 20%;"></div>
                    </div>
                    <span style="color: var(--color-accent); font-weight: bold; width: 30px;">6</span>
                </div>

                 <div class="bar-group">
                    <span class="bar-label">2010-e</span>
                    <div class="bar-rail">
                        <div class="bar-fill" style="width: 9.99%;"></div>
                    </div>
                    <span style="color: var(--color-accent); font-weight: bold; width: 30px;">3</span>
                </div>


            </div>
        </section>

    </main>

    <footer class="site-footer">
        <p>FilmShare - Premium Arhiva Filmskih Klasika</p>
        <p style="font-size: 0.75rem;">Projekt iz Web Programiranja 2025/2026. Sva prava pridrzana.</p>
    </footer>

</body>
</html>
