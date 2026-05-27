<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/auth.php';

if (isLoggedIn()) {
	header('Location: index.php');
	exit;
}

$error = '';
$success = '';
$mode = $_GET['mode'] ?? 'login';
$redirect = $_GET['redirect'] ?? ($_POST['redirect'] ?? 'index.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$mode = $_POST['mode'] ?? 'login';
	$redirect = $_POST['redirect'] ?? 'index.php';

	if ($mode === 'register') {
		$ime = trim($_POST['korisnicko_ime'] ?? '');
		$email = trim($_POST['email'] ?? '');
		$loz = $_POST['lozinka'] ?? '';
		$loz2 = $_POST['lozinka2'] ?? '';

		if (strlen($ime) < 3) {
			$error = 'Korisničko ime mora imati najmanje 3 znaka.';
		} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$error = 'Neispravna e-mail adresa.';
		} elseif (strlen($loz) < 6) {
			$error = 'Lozinka mora imati najmanje 6 znakova.';
		} elseif ($loz !== $loz2) {
			$error = 'Lozinke se ne podudaraju.';
		} else {
			$stmt = $conn->prepare('SELECT id FROM korisnici WHERE korisnicko_ime = ? OR email = ?');
			if (!$stmt) {
				$error = 'DB greška (SELECT): ' . htmlspecialchars($conn->error);
			} else {
				$stmt->bind_param('ss', $ime, $email);
				$stmt->execute();
				$stmt->store_result();

				if ($stmt->num_rows > 0) {
					$error = 'Korisničko ime ili e-mail već postoji.';
				} else {
					$hash = password_hash($loz, PASSWORD_BCRYPT);
					$ins = $conn->prepare('INSERT INTO korisnici (korisnicko_ime, email, lozinka) VALUES (?, ?, ?)');
					if (!$ins) {
						$error = 'DB greška (INSERT): ' . htmlspecialchars($conn->error);
					} else {
						$ins->bind_param('sss', $ime, $email, $hash);
						$ins->execute();
						
						$user_id = $conn->insert_id;
						session_regenerate_id(true);
						$_SESSION['user_id'] = $user_id;
						$_SESSION['username'] = $ime;
						$_SESSION['role'] = 'user';
						
						header('Location: index.php');
						exit;
					}
				}
			}
		}
	} else {
		$ime = trim($_POST['korisnicko_ime'] ?? '');
		$loz = $_POST['lozinka'] ?? '';

		if ($ime === '' || $loz === '') {
			$error = 'Unesite korisničko ime i lozinku.';
		} else {
			$stmt = $conn->prepare('SELECT id, korisnicko_ime, lozinka, uloga FROM korisnici WHERE korisnicko_ime = ?');
			if (!$stmt) {
				$error = 'DB greška: ' . htmlspecialchars($conn->error);
			} else {
				$stmt->bind_param('s', $ime);
				$stmt->execute();
				$user = $stmt->get_result()->fetch_assoc();

				if ($user && password_verify($loz, $user['lozinka'])) {
					session_regenerate_id(true);
					$_SESSION['user_id'] = $user['id'];
					$_SESSION['username'] = $user['korisnicko_ime'];
					$_SESSION['role'] = $user['uloga'] ?? 'user';
					header('Location: ' . ($redirect ?: 'index.php'));
					exit;
				}

				$error = 'Pogrešno korisničko ime ili lozinka.';
			}
		}
	}
}
?>
<!DOCTYPE html>
<html lang="hr">

<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta name="description" content="Prijava i registracija FilmShare korisnika.">
	<title>Prijava - FilmShare</title>
	<link rel="stylesheet" href="styles/style.css?v=2">
	<style>
		.auth-wrapper {
			max-width: 760px;
			margin: 0 auto;
			padding: 40px 4% 80px;
		}

		.auth-panel {
			background: var(--color-card);
			border: 1px solid var(--color-border);
			box-shadow: var(--shadow-card);
			border-radius: 8px;
			padding: 30px;
		}

		.auth-tabs {
			display: flex;
			gap: 10px;
			margin-bottom: 24px;
			flex-wrap: wrap;
		}

		.auth-tabs a {
			color: var(--color-text);
			text-decoration: none;
			padding: 10px 16px;
			border: 1px solid var(--color-border);
			border-radius: 4px;
		}

		.auth-tabs a.active {
			background: var(--color-accent);
			border-color: var(--color-accent);
		}

		.alert {
			padding: 12px 14px;
			border-radius: 6px;
			margin-bottom: 16px;
		}

		.alert.error {
			background: #3b1111;
			color: #ffd6d6;
		}

		.alert.success {
			background: #16351f;
			color: #c8f5d2;
		}

		.auth-form {
			display: grid;
			gap: 16px;
		}

		.form-group {
			display: grid;
			gap: 8px;
		}

		.form-group input {
			padding: 10px 12px;
			border-radius: 4px;
			border: 1px solid var(--color-border);
			background: #222;
			color: var(--color-text);
		}

		.btn-auth {
			width: 100%;
			margin-bottom: 0;
		}

		.back-link {
			margin-top: 18px;
			color: var(--color-text-muted);
		}

		.back-link a {
			color: var(--color-accent);
			text-decoration: none;
		}
	</style>
</head>

<body>
	<header class="site-header">
		<div class="header-inner">
			<div class="logo">
				<h1>FilmShare</h1>
			</div>
			<a href="index.php" class="cta-btn" style="margin-bottom: 0; white-space: nowrap;">Početna</a>
		</div>
	</header>

	<nav class="main-nav">
		<ul class="nav-menu">
			<li><a href="index.php">Početna</a></li>
			<li><a href="index.php#katalog">Katalog</a></li>
			<li><a href="pages/grafikon.php">Statistika</a></li>
			<li><a href="slike.php">Slike</a></li>
			<li><a href="login.php">Prijava</a></li>
		</ul>
	</nav>

	<main class="auth-wrapper">
		<section class="auth-panel">
			<h2>Prijava ili registracija</h2>
			<p style="color: var(--color-text-muted); margin-bottom: 18px;">Prijavite se kako biste koristili osobne funkcije i spremili svoju košaricu.</p>

			<div class="auth-tabs">
				<a href="login.php?mode=login<?php echo $redirect !== 'index.php' ? '&redirect=' . urlencode($redirect) : ''; ?>" class="<?php echo $mode === 'login' ? 'active' : ''; ?>">Prijava</a>
				<a href="login.php?mode=register<?php echo $redirect !== 'index.php' ? '&redirect=' . urlencode($redirect) : ''; ?>" class="<?php echo $mode === 'register' ? 'active' : ''; ?>">Registracija</a>
			</div>

			<?php if ($error): ?>
				<div class="alert error"><?php echo htmlspecialchars($error); ?></div>
			<?php endif; ?>

			<?php if ($success): ?>
				<div class="alert success"><?php echo htmlspecialchars($success); ?></div>
			<?php endif; ?>

			<?php if ($mode === 'login'): ?>
				<form method="POST" action="login.php">
					<input type="hidden" name="mode" value="login">
					<input type="hidden" name="redirect" value="<?php echo htmlspecialchars($redirect); ?>">
					<div class="auth-form">
						<div class="form-group">
							<label for="korisnicko_ime">Korisničko ime</label>
							<input type="text" id="korisnicko_ime" name="korisnicko_ime" required autocomplete="username">
						</div>
						<div class="form-group">
							<label for="lozinka">Lozinka</label>
							<input type="password" id="lozinka" name="lozinka" required autocomplete="current-password">
						</div>
						<button type="submit" class="cta-btn btn-auth">Prijavi se</button>
					</div>
				</form>
			<?php else: ?>
				<form method="POST" action="login.php">
					<input type="hidden" name="mode" value="register">
					<input type="hidden" name="redirect" value="<?php echo htmlspecialchars($redirect); ?>">
					<div class="auth-form">
						<div class="form-group">
							<label for="korisnicko_ime_reg">Korisničko ime</label>
							<input type="text" id="korisnicko_ime_reg" name="korisnicko_ime" required minlength="3" autocomplete="username">
						</div>
						<div class="form-group">
							<label for="email">E-mail</label>
							<input type="email" id="email" name="email" required autocomplete="email">
						</div>
						<div class="form-group">
							<label for="lozinka_reg">Lozinka</label>
							<input type="password" id="lozinka_reg" name="lozinka" required minlength="6" autocomplete="new-password">
						</div>
						<div class="form-group">
							<label for="lozinka2">Potvrdi lozinku</label>
							<input type="password" id="lozinka2" name="lozinka2" required autocomplete="new-password">
						</div>
						<button type="submit" class="cta-btn btn-auth">Registriraj se</button>
					</div>
				</form>
			<?php endif; ?>

			<div class="back-link"><a href="index.php">← Natrag na početnu</a></div>
		</section>
	</main>

	<footer class="site-footer">
		<p>FilmShare — Premium Arhiva Filmskih Klasika</p>
		<p style="font-size: 0.75rem;">Projekt iz Web Programiranja 2025/2026. Sva prava pridržana.</p>
	</footer>
</body>

</html>
