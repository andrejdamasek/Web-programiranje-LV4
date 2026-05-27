CREATE DATABASE IF NOT EXISTS videoteka;
USE videoteka;

CREATE TABLE IF NOT EXISTS korisnici (
  id INT AUTO_INCREMENT PRIMARY KEY,
  korisnicko_ime VARCHAR(100) NOT NULL UNIQUE,
  email VARCHAR(255) NOT NULL UNIQUE,
  lozinka VARCHAR(255) NOT NULL,
  uloga ENUM('user','admin') DEFAULT 'user'
);

CREATE TABLE IF NOT EXISTS filmovi (
  id INT AUTO_INCREMENT PRIMARY KEY,
  naslov VARCHAR(255) NOT NULL,
  godina INT NOT NULL,
  zanr VARCHAR(100) NOT NULL,
  trajanje INT NOT NULL,
  ocjena FLOAT,
  reziser VARCHAR(255),
  zemlja VARCHAR(100)
);

CREATE TABLE IF NOT EXISTS zeljeni_filmovi (
  id INT AUTO_INCREMENT PRIMARY KEY,
  korisnik_id INT NOT NULL,
  film_id INT NOT NULL,
  dodano_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE(korisnik_id, film_id),
  FOREIGN KEY (korisnik_id) REFERENCES korisnici(id) ON DELETE CASCADE,
  FOREIGN KEY (film_id) REFERENCES filmovi(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS film_ratings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  film_id INT NOT NULL,
  ocjena INT NOT NULL,
  UNIQUE(user_id, film_id),
  FOREIGN KEY (user_id) REFERENCES korisnici(id) ON DELETE CASCADE,
  FOREIGN KEY (film_id) REFERENCES filmovi(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS slike (
  id INT AUTO_INCREMENT PRIMARY KEY,
  naziv_datoteke VARCHAR(255),
  opis VARCHAR(255),
  putanja VARCHAR(255),
  izvor VARCHAR(50) DEFAULT 'lokalno',
  added_by INT,
  FOREIGN KEY (added_by) REFERENCES korisnici(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS ocjene (
  id INT AUTO_INCREMENT PRIMARY KEY,
  id_korisnik INT,
  id_slika INT,
  ocjena INT,
  vrijeme_ocjene TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE(id_korisnik, id_slika),
  FOREIGN KEY (id_korisnik) REFERENCES korisnici(id) ON DELETE CASCADE,
  FOREIGN KEY (id_slika) REFERENCES slike(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS posudbe (
  id INT AUTO_INCREMENT PRIMARY KEY,
  korisnik_id INT NOT NULL,
  broj_stavki INT NOT NULL DEFAULT 0,
  datum_posudbe TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (korisnik_id) REFERENCES korisnici(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS posudba_stavke (
  id INT AUTO_INCREMENT PRIMARY KEY,
  posudba_id INT NOT NULL,
  naslov VARCHAR(255) NOT NULL,
  zanr VARCHAR(120) NOT NULL,
  godina INT NOT NULL,
  trajanje INT NOT NULL,
  ocjena FLOAT,
  FOREIGN KEY (posudba_id) REFERENCES posudbe(id) ON DELETE CASCADE
);