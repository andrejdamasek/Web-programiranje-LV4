const CART_KEY = 'filmshare_kosarica';
let kosarica = [];
let sviFilmovi = [];
let zeljeniFilmovi = new Set();

function filmKey(film) {
    return `${film.naslov}-${film.godina}`;
}

function getCookieValue(name) {
    const parts = document.cookie ? document.cookie.split('; ') : [];
    const target = parts.find(p => p.startsWith(name + '='));
    return target ? decodeURIComponent(target.split('=').slice(1).join('=')) : null;
}

function setCookieValue(name, value) {
    document.cookie = `${name}=${encodeURIComponent(value)}; path=/; max-age=${60 * 60 * 24 * 30}; samesite=lax`;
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

function jeUZeljenim(film) {
    return zeljeniFilmovi.has(filmKey(film));
}

async function ucitajZeljeneFilmove() {
    try {
        const response = await fetch('zeljeni_filmovi.php?ajax=1');
        if (!response.ok) {
            return;
        }

        const data = await response.json();
        zeljeniFilmovi = new Set(Array.isArray(data) ? data : []);
        osvjeziGumbeTablice();
    } catch (err) {
        zeljeniFilmovi = new Set();
    }
}

document.addEventListener("DOMContentLoaded", () => {
    ucitajKosaricu();
    ucitajZeljeneFilmove();
    ucitajPodatke();
    postaviEventListenere();
    osvjeziPrikazKosarice();
});

function ucitajKosaricu() {
    const spremljeno = readCartRaw();
    if (!spremljeno) {
        kosarica = [];
        return;
    }

    try {
        const parsed = JSON.parse(spremljeno);
        kosarica = Array.isArray(parsed) ? parsed : [];
    } catch (err) {
        kosarica = [];
    }
}

function spremiKosaricu() {
    writeCartRaw(JSON.stringify(kosarica));
}

function jeUFmtKosarici(film) {
    return kosarica.some(f => f.naslov === film.naslov && f.godina === film.godina);
}

function ukloniIzKosarice(film) {
    kosarica = kosarica.filter(f => !(f.naslov === film.naslov && f.godina === film.godina));
    spremiKosaricu();
    osvjeziPrikazKosarice();
}

function osvjeziGumbeTablice() {
    document.querySelectorAll('button[data-film-key]').forEach(button => {
        const film = button.__film;
        if (!film) return;

        if (button.dataset.tip === 'cart') {
            if (jeUFmtKosarici(film)) {
                button.textContent = 'UKLONI';
                button.className = 'btn-ukloni';
            } else {
                button.textContent = 'DODAJ';
                button.className = 'btn-dodaj';
            }
        }

        if (button.dataset.tip === 'favorite') {
            if (jeUZeljenim(film)) {
                button.textContent = '♥';
                button.className = 'btn-heart active';
                button.title = 'Ukloni iz željenih filmova';
            } else {
                button.textContent = '♡';
                button.className = 'btn-heart';
                button.title = 'Dodaj u željene filmove';
            }
        }
    });
}

async function toggleZeljeniFilm(film, button) {
    if (!window.FILMSHARE_IS_LOGGED_IN) {
        window.location.href = 'login.php?redirect=index.php';
        return;
    }

    const action = jeUZeljenim(film) ? 'remove' : 'add';

    try {
        const response = await fetch('zeljeni_filmovi.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ action, film })
        });

        const data = await response.json();
        if (!response.ok || !data.ok) {
            alert(data.message || 'Nije moguće ažurirati željene filmove.');
            return;
        }

        if (action === 'add') {
            zeljeniFilmovi.add(filmKey(film));
        } else {
            zeljeniFilmovi.delete(filmKey(film));
        }

        if (button) {
            if (action === 'add') {
                button.textContent = '♥';
                button.className = 'btn-heart active';
                button.title = 'Ukloni iz željenih filmova';
            } else {
                button.textContent = '♡';
                button.className = 'btn-heart';
                button.title = 'Dodaj u željene filmove';
            }
        }

        osvjeziGumbeTablice();
    } catch (err) {
        alert('Greška pri komunikaciji sa serverom.');
    }
}

function ucitajPodatke() {
    fetch('movies.csv')
        .then(res => res.text())
        .then(csv => {
            const rezultat = Papa.parse(csv, {
                header: true,
                skipEmptyLines: true
            });

            // Mapiranje podataka iz CSV-a u objekte
            sviFilmovi = rezultat.data.map(film => ({
                naslov: film.Naslov,
                zanr: film.Zanr,
                godina: parseInt(film.Godina),
                trajanje: film.Trajanje_min,
                ocjena: parseFloat(film.Ocjena)
            }));

            // Inicijalni prikaz svih filmova
            prikaziTablicu(sviFilmovi);
        });
}

function postaviEventListenere() {
    // Ažuriranje prikaza vrijednosti slidera dok se pomiče
    const slider = document.getElementById('filter-rating');
    const display = document.getElementById('rating-value');
    if (slider && display) {
        slider.addEventListener('input', () => {
            display.textContent = slider.value;
        });
    }

    // Gumb za filtriranje
    const btnFiltriraj = document.getElementById('btn-filtriraj');
    if (btnFiltriraj) {
        btnFiltriraj.addEventListener('click', filtrirajPodatke);
    }
}

function filtrirajPodatke() {
    // Dohvaćanje vrijednosti iz elemenata
    const unosNaslov = document.getElementById('filter-title').value.toLowerCase();
    const minOcjena = parseFloat(document.getElementById('filter-rating').value);
    const odabranaEra = document.querySelector('input[name="era"]:checked').value;

    const filtrirani = sviFilmovi.filter(film => {
        // 1. Filter po naslovu
        const naslovMatch = film.naslov.toLowerCase().includes(unosNaslov);
        
        // 2. Filter po ocjeni
        const ocjenaMatch = film.ocjena >= minOcjena;
        
        // 3. Filter po eri (Radio gumbi)
        let eraMatch = true;
        if (odabranaEra === 'vintage') eraMatch = film.godina < 1980;
        else if (odabranaEra === 'classic') eraMatch = film.godina >= 1980 && film.godina < 2000;
        else if (odabranaEra === 'modern') eraMatch = film.godina >= 2000;

        return naslovMatch && ocjenaMatch && eraMatch;
    });

    prikaziTablicu(filtrirani);
}




// --- Postojeće funkcije (dohvat, filtriranje) ostaju, ali ažuriramo prikaziTablicu ---

function prikaziTablicu(podaci) {
    const tbody = document.getElementById('movies-body');
    tbody.innerHTML = '';

    if (podaci.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6">Nema rezultata.</td></tr>';
        return;
    }

    podaci.forEach(film => {
        const row = document.createElement('tr');
        
        // Generiramo sadržaj retka
        row.innerHTML = `
            <td>${film.naslov}</td>
            <td>${film.zanr}</td>
            <td>${film.godina}</td>
            <td>${film.trajanje} min</td>
            <td style="font-weight: bold; color: #ffd700;">${film.ocjena}</td>
            <td></td> 
        `;

        const akcije = document.createElement('div');
        akcije.style.display = 'flex';
        akcije.style.gap = '8px';
        akcije.style.alignItems = 'center';

        const btnDodaj = document.createElement('button');
        btnDodaj.dataset.filmKey = `${film.naslov}-${film.godina}`;
        btnDodaj.dataset.tip = 'cart';
        btnDodaj.__film = film;

        if (jeUFmtKosarici(film)) {
            btnDodaj.textContent = 'UKLONI';
            btnDodaj.className = 'btn-ukloni';
        } else {
            btnDodaj.textContent = 'DODAJ';
            btnDodaj.className = 'btn-dodaj';
        }

        btnDodaj.onclick = () => toggleKosarica(film, btnDodaj);

        const btnSrce = document.createElement('button');
        btnSrce.dataset.filmKey = `${film.naslov}-${film.godina}`;
        btnSrce.dataset.tip = 'favorite';
        btnSrce.__film = film;

        if (jeUZeljenim(film)) {
            btnSrce.textContent = '♥';
            btnSrce.className = 'btn-heart active';
            btnSrce.title = 'Ukloni iz željenih filmova';
        } else {
            btnSrce.textContent = '♡';
            btnSrce.className = 'btn-heart';
            btnSrce.title = 'Dodaj u željene filmove';
        }

        btnSrce.onclick = () => toggleZeljeniFilm(film, btnSrce);

        akcije.appendChild(btnDodaj);
        akcije.appendChild(btnSrce);
        
        // Ubacujemo gumb u zadnju ćeliju (td)
        row.cells[5].appendChild(akcije);
        tbody.appendChild(row);
    });
}

// --- Logika košarice ---

function dodajUKosaricu(film) {
    // Provjera je li film već dodan (koristimo naslov kao ključ)
    const postoji = kosarica.find(f => f.naslov === film.naslov && f.godina === film.godina);
    
    if (!postoji) {
        kosarica.push(film);
        spremiKosaricu();
        osvjeziPrikazKosarice();
    }
}

function toggleKosarica(film, button) {
    if (jeUFmtKosarici(film)) {
        ukloniIzKosarice(film);
        if (button) {
            button.textContent = 'DODAJ';
            button.className = 'btn-dodaj';
        }
    } else {
        dodajUKosaricu(film);
        if (button) {
            button.textContent = 'UKLONI';
            button.className = 'btn-ukloni';
        }
    }

    osvjeziGumbeTablice();
}

function osvjeziPrikazKosarice() {
    const brojac = document.getElementById('brojac-kosarice');
    const pregled = document.getElementById('pregled-kosarice');

    if (brojac) {
        brojac.textContent = kosarica.length;
    }

    if (pregled) {
        if (kosarica.length === 0) {
            pregled.innerHTML = '<li style="color: var(--color-text-muted);">Košarica je prazna.</li>';
            return;
        }

        pregled.innerHTML = kosarica
            .map(film => `
                <li style="padding: 8px 10px; border: 1px solid var(--color-border); border-radius: 4px; background: rgba(255,255,255,0.03);">
                    <strong>${film.naslov}</strong><br>
                    <small style="color: var(--color-text-muted);">${film.godina} | ${film.zanr}</small>
                </li>
            `)
            .join('');
    }
}