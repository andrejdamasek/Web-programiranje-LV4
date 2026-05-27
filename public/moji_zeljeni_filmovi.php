<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/auth.php';

if (!isLoggedIn()) {
    header('Location: login.php?redirect=' . urlencode('moji_zeljeni_filmovi.php'));
    exit;
}

$isLoggedIn = true;
$authHref = 'logout.php';
$authLabel = 'Odjava';
$authSuffix = ' (' . currentUsername() . ')';

$filmovi = [];
$stmt = $conn->prepare(
    'SELECT f.id, f.naslov, f.zanr, f.godina, f.trajanje, f.ocjena, zf.dodano_at
     FROM zeljeni_filmovi zf
     INNER JOIN filmovi f ON f.id = zf.film_id
     WHERE zf.korisnik_id = ?
     ORDER BY zf.dodano_at DESC'
);

if ($stmt) {
    $uid = currentUserId();
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $filmovi = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="hr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Osobna videoteka željenih filmova FilmShare korisnika.">
    <title>Moji željeni filmovi | FilmShare</title>
    <link rel="stylesheet" href="styles/style.css?v=2">
    <style>
        .wishlist-page {
            max-width: var(--max-width);
            margin: 0 auto;
            padding: 36px 4% 60px;
        }

        .wishlist-panel {
            background: var(--color-card);
            border: 1px solid var(--color-border);
            border-radius: 8px;
            padding: 24px;
            box-shadow: var(--shadow-card);
        }

        .wishlist-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 16px;
            margin-top: 20px;
        }

        .wishlist-card {
            border: 1px solid var(--color-border);
            border-radius: 6px;
            padding: 16px;
            background: rgba(255,255,255,0.03);
            display: grid;
            gap: 10px;
        }

        .wishlist-meta {
            color: var(--color-text-muted);
            font-size: 0.9rem;
        }

        .wishlist-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn-wishlist-remove {
            background: #ff6b9d;
            border: none;
            color: #fff;
            padding: 8px 12px;
            border-radius: 4px;
            cursor: pointer;
        }

        .btn-wishlist-remove:hover {
            filter: brightness(0.95);
        }

        .btn-wishlist-back {
            display: inline-block;
            text-decoration: none;
            margin-bottom: 0;
        }

        .empty-state {
            color: var(--color-text-muted);
            padding: 18px 0 0;
        }
    </style>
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
            <li><a href="index.php">Početna</a></li>
            <li><a href="index.php#katalog">Katalog</a></li>
            <li><a href="moji_zeljeni_filmovi.php">Moji željeni filmovi</a></li>
            <li><a href="kosarica.php">Košarica</a></li>
            <li><a href="pages/grafikon.php">Statistika</a></li>
            <li><a href="<?php echo htmlspecialchars($authHref); ?>"><?php echo htmlspecialchars($authLabel . $authSuffix); ?></a></li>
        </ul>
    </nav>

    <main class="wishlist-page">
        <section class="wishlist-panel">
            <h2>Moji željeni filmovi</h2>
            <p style="color: var(--color-text-muted); margin-bottom: 10px;">Ovdje su filmovi koje si označio srcem na početnoj stranici.</p>
            <a href="index.php" class="cta-btn btn-wishlist-back">Natrag na katalog</a>

            <?php if (empty($filmovi)): ?>
                <p class="empty-state">Još nema dodanih željenih filmova.</p>
            <?php else: ?>
                <div class="wishlist-grid">
                    <?php foreach ($filmovi as $film): ?>
                        <article class="wishlist-card" data-film-id="<?php echo (int) $film['id']; ?>">
                            <div>
                                <h3 style="margin-bottom: 8px;"><?php echo htmlspecialchars($film['naslov']); ?></h3>
                                <div class="wishlist-meta"><?php echo htmlspecialchars($film['godina'] . ' | ' . $film['zanr'] . ' | ' . $film['trajanje'] . ' min'); ?></div>
                                <div class="wishlist-meta">Ocjena: <?php echo htmlspecialchars((string) $film['ocjena']); ?></div>
                            </div>
                            <div class="wishlist-actions">
                                <button class="btn-wishlist-remove" data-action="remove" data-film-id="<?php echo (int) $film['id']; ?>">Ukloni iz željenih</button>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <footer class="site-footer">
        <p>FilmShare — Premium Arhiva Filmskih Klasika</p>
        <p style="font-size: 0.75rem;">Projekt iz Web Programiranja 2025/2026. Sva prava pridržana.</p>
    </footer>

    <script>
        document.querySelectorAll('[data-action="remove"]').forEach(button => {
            button.addEventListener('click', async () => {
                const card = button.closest('.wishlist-card');
                const filmId = Number(button.getAttribute('data-film-id'));

                button.disabled = true;
                try {
                    const response = await fetch('zeljeni_filmovi.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            action: 'remove',
                            film: {
                                film_id: filmId
                            }
                        })
                    });

                    const data = await response.json();
                    if (!response.ok || !data.ok) {
                        alert(data.message || 'Nije moguće ukloniti film.');
                        return;
                    }

                    if (card) {
                        card.remove();
                    }

                    if (!document.querySelector('.wishlist-card')) {
                        location.reload();
                    }
                } catch (err) {
                    alert('Greška pri komunikaciji sa serverom.');
                } finally {
                    button.disabled = false;
                }
            });
        });
    </script>
</body>
</html>
