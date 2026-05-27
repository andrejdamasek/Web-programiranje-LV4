<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/auth.php';

if (!isLoggedIn()) {
    header('Location: login.php?redirect=' . urlencode('kosarica.php'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');

    $payload = json_decode(file_get_contents('php://input'), true);
    $items = $payload['items'] ?? [];

    if (!is_array($items) || count($items) === 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Košarica je prazna.']);
        exit;
    }

    $userId = currentUserId();
    if (!$userId) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'message' => 'Morate biti prijavljeni.']);
        exit;
    }

    try {
        $conn->begin_transaction();

        $brojStavki = count($items);
        $posudbaStmt = $conn->prepare('INSERT INTO posudbe (korisnik_id, broj_stavki) VALUES (?, ?)');
        if (!$posudbaStmt) {
            throw new Exception('Ne mogu kreirati posudbu.');
        }
        $posudbaStmt->bind_param('ii', $userId, $brojStavki);
        $posudbaStmt->execute();
        $posudbaId = $conn->insert_id;

        $stavkaStmt = $conn->prepare('INSERT INTO posudba_stavke (posudba_id, naslov, zanr, godina, trajanje, ocjena) VALUES (?, ?, ?, ?, ?, ?)');
        if (!$stavkaStmt) {
            throw new Exception('Ne mogu spremiti stavke posudbe.');
        }

        foreach ($items as $film) {
            $naslov = trim((string) ($film['naslov'] ?? ''));
            $zanr = trim((string) ($film['zanr'] ?? 'Nepoznato'));
            $godina = (int) ($film['godina'] ?? 0);
            $trajanje = (int) ($film['trajanje'] ?? 0);
            $ocjena = (float) ($film['ocjena'] ?? 0);

            if ($naslov === '' || $godina <= 0) {
                continue;
            }

            $stavkaStmt->bind_param('issiid', $posudbaId, $naslov, $zanr, $godina, $trajanje, $ocjena);
            $stavkaStmt->execute();
        }

        $conn->commit();
        echo json_encode(['ok' => true, 'message' => 'Posudba je uspješno spremljena.']);
    } catch (Throwable $e) {
        $conn->rollback();
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'Greška prilikom spremanja posudbe.']);
    }

    exit;
}

$isLoggedIn = isLoggedIn();
$authHref = $isLoggedIn ? 'logout.php' : 'login.php';
$authLabel = $isLoggedIn ? 'Odjava' : 'Prijava';
$authSuffix = $isLoggedIn ? ' (' . currentUsername() . ')' : '';

?>
<!DOCTYPE html>
<html lang="hr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Košarica i povijest posudbe FilmShare korisnika.">
    <title>Košarica | FilmShare</title>
    <link rel="stylesheet" href="styles/style.css?v=2">
    <style>
        .cart-page {
            max-width: var(--max-width);
            margin: 0 auto;
            padding: 32px 4% 60px;
            display: grid;
            gap: 24px;
        }

        .cart-panel {
            background: var(--color-card);
            border: 1px solid var(--color-border);
            border-radius: 8px;
            padding: 24px;
            box-shadow: var(--shadow-card);
        }

        .cart-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            border-bottom: 1px solid var(--color-border);
            padding: 12px 0;
        }

        .cart-item:last-child {
            border-bottom: none;
        }

        .btn-remove {
            background: #8c1a1a;
            border: none;
            color: #fff;
            padding: 6px 10px;
            border-radius: 4px;
            cursor: pointer;
        }

        .history-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }

        .history-table th,
        .history-table td {
            text-align: left;
            padding: 10px;
            border-bottom: 1px solid var(--color-border);
        }

        .status-msg {
            min-height: 22px;
            color: var(--color-text-muted);
            margin-top: 10px;
        }
    </style>
</head>
<body>
    <header class="site-header">
        <div class="header-inner">
            <div class="logo">
                <h1>FilmShare</h1>
            </div>
            <a href="<?php echo htmlspecialchars($authHref); ?>" class="cta-btn" style="margin-bottom: 0; white-space: nowrap;">
                <?php echo htmlspecialchars($authLabel . $authSuffix); ?>
            </a>
        </div>
    </header>

    <nav class="main-nav">
        <ul class="nav-menu">
            <li><a href="index.php">Početna</a></li>
			<li><a href="#katalog">Katalog</a></li>
			<li><a href="moji_zeljeni_filmovi.php">Moji željeni filmovi</a></li>
			<li><a href="kosarica.php">Košarica</a></li>
			<li><a href="pages/grafikon.php">Statistika</a></li>
			<li><a href="<?php echo htmlspecialchars($authHref); ?>"><?php echo htmlspecialchars($authLabel . $authSuffix); ?></a></li>
        </ul>
    </nav>

    <main class="cart-page">
        <section class="cart-panel">
            <h2>Moja košarica</h2>
            <p style="color: var(--color-text-muted); margin-bottom: 12px;">Ovdje možeš ukloniti filmove i potvrditi posudbu.</p>

            <div id="cart-list"></div>

            <div style="display: flex; gap: 12px; margin-top: 16px; flex-wrap: wrap;">
                <a href="index.php" class="cta-btn" style="margin-bottom: 0;">Natrag na katalog</a>
                <a href="pages/grafikon.php" class="cta-btn" style="margin-bottom: 0;">Detaljan uvid povijesti</a>
                <button id="confirm-rental" class="cta-btn" style="margin-bottom: 0;">Potvrdi posudbu</button>
            </div>
            <div id="status-msg" class="status-msg"></div>
        </section>
    </main>

    <footer class="site-footer">
        <p>FilmShare — Premium Arhiva Filmskih Klasika</p>
        <p style="font-size: 0.75rem;">Projekt iz Web Programiranja 2025/2026. Sva prava pridržana.</p>
    </footer>

    <script>
        const CART_KEY = 'filmshare_kosarica';
        const cartList = document.getElementById('cart-list');
        const statusMsg = document.getElementById('status-msg');
        const confirmBtn = document.getElementById('confirm-rental');

        function getCookieValue(name) {
            const parts = document.cookie ? document.cookie.split('; ') : [];
            const target = parts.find(p => p.startsWith(name + '='));
            return target ? decodeURIComponent(target.split('=').slice(1).join('=')) : null;
        }

        function setCookieValue(name, value) {
            document.cookie = `${name}=${encodeURIComponent(value)}; path=/; max-age=${60 * 60 * 24 * 30}; samesite=lax`;
        }

        function clearCookieValue(name) {
            document.cookie = `${name}=; path=/; max-age=0; samesite=lax`;
        }

        function readCartRaw() {
            try {
                const ls = localStorage.getItem(CART_KEY);
                if (ls !== null) return ls;
            } catch (err) {
                // localStorage may be blocked by browser privacy settings
            }

            return getCookieValue(CART_KEY);
        }

        function writeCartRaw(raw) {
            try {
                localStorage.setItem(CART_KEY, raw);
            } catch (err) {
                // Continue with cookie fallback
            }

            setCookieValue(CART_KEY, raw);
        }

        function clearCartRaw() {
            try {
                localStorage.removeItem(CART_KEY);
            } catch (err) {
                // Ignore localStorage error and continue with cookie cleanup
            }

            clearCookieValue(CART_KEY);
        }

        function loadCart() {
            const raw = readCartRaw();
            if (!raw) return [];

            try {
                const parsed = JSON.parse(raw);
                return Array.isArray(parsed) ? parsed : [];
            } catch (err) {
                return [];
            }
        }

        function saveCart(items) {
            writeCartRaw(JSON.stringify(items));
        }

        function removeItem(index) {
            const items = loadCart();
            items.splice(index, 1);
            saveCart(items);
            renderCart();
        }

        function renderCart() {
            const items = loadCart();
            if (items.length === 0) {
                cartList.innerHTML = '<p style="color: var(--color-text-muted);">Košarica je prazna.</p>';
                return;
            }

            cartList.innerHTML = items.map((film, index) => `
                <div class="cart-item">
                    <div>
                        <strong>${film.naslov}</strong><br>
                        <small>${film.godina} | ${film.zanr} | ${film.trajanje} min | ${film.ocjena}</small>
                    </div>
                    <button class="btn-remove" data-index="${index}">Ukloni</button>
                </div>
            `).join('');

            cartList.querySelectorAll('.btn-remove').forEach(btn => {
                btn.addEventListener('click', () => {
                    const index = Number(btn.getAttribute('data-index'));
                    removeItem(index);
                });
            });
        }

        async function confirmRental() {
            const items = loadCart();
            if (items.length === 0) {
                statusMsg.textContent = 'Košarica je prazna.';
                return;
            }

            confirmBtn.disabled = true;
            statusMsg.textContent = 'Spremanje posudbe...';

            try {
                const res = await fetch('kosarica.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({ items })
                });

                const data = await res.json();
                if (!res.ok || !data.ok) {
                    statusMsg.textContent = data.message || 'Greška pri spremanju posudbe.';
                    return;
                }

                clearCartRaw();
                window.location.reload();
            } catch (err) {
                statusMsg.textContent = 'Greška pri komunikaciji sa serverom.';
            } finally {
                confirmBtn.disabled = false;
            }
        }

        confirmBtn.addEventListener('click', confirmRental);
        renderCart();
    </script>
</body>
</html>