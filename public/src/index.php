<?php
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

require_once __DIR__ . '/../../lib/database.php';

$isHttps = isset($_SERVER['HTTPS'])
    && $_SERVER['HTTPS'] !== 'off';

const SESSION_DUREE = 60 * 60 * 24 * 2;

ini_set('session.gc_maxlifetime', (string) SESSION_DUREE);

session_set_cookie_params([
    'lifetime' => SESSION_DUREE,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);

session_start();

require_once '/var/www/compte/config/database.php';
require_once '/var/www/compte/config/services.php';

// Vérification de la connexion
if (!isset($_SESSION['utilisateur_id'])) {
    http_response_code(401);
    exit('Connexion requise.');
}

$utilisateurId = (int) $_SESSION['utilisateur_id'];

// Vérification des autorisations
try {
    $autorise = utilisateurAAccesService(
        $pdo,
        $utilisateurId,
        'meteo'
    );
} catch (Throwable $exception) {

    error_log(
        'Erreur autorisation météo : '
        . $exception->getMessage()
    );

    http_response_code(500);
    exit('Erreur de vérification des autorisations.');
}

if (!$autorise) {
    http_response_code(403);
    exit('Accès non autorisé.');
}

// Protection CSRF
$csrfToken = $_SESSION['csrf_token'] ?? '';

if (!is_string($csrfToken) || $csrfToken === '') {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $csrfToken = $_SESSION['csrf_token'];
}

// Fonction d'échappement HTML
function e(string $valeur): string
{
    return htmlspecialchars(
        $valeur,
        ENT_QUOTES,
        'UTF-8'
    );
}

// Enregistrement du lieu
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    header('Content-Type: application/json; charset=utf-8');

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token)
        || !hash_equals($csrfToken, $token)
    ) {
        http_response_code(403);

        echo json_encode([
            'success' => false,
            'message' => 'Jeton de sécurité invalide.'
        ]);

        exit;
    }

    $ville = trim((string) ($_POST['ville'] ?? ''));
    $pays = trim((string) ($_POST['pays'] ?? ''));
    $latitude = $_POST['latitude'] ?? '';
    $longitude = $_POST['longitude'] ?? '';

    if (
        $ville === ''
        || mb_strlen($ville) > 150
        || mb_strlen($pays) > 100
        || !is_numeric($latitude)
        || !is_numeric($longitude)
    ) {
        http_response_code(400);

        echo json_encode([
            'success' => false,
            'message' => 'Informations géographiques invalides.'
        ]);

        exit;
    }

    $latitude = (float) $latitude;
    $longitude = (float) $longitude;

    if (
        !is_finite($latitude)
        || !is_finite($longitude)
        || $latitude < -90
        || $latitude > 90
        || $longitude < -180
        || $longitude > 180
    ) {
        http_response_code(400);

        echo json_encode([
            'success' => false,
            'message' => 'Coordonnées GPS invalides.'
        ]);

        exit;
    }

    try {

        $sql = "
            INSERT INTO preferences (
                utilisateur_id,
                ville,
                pays,
                latitude,
                longitude
            )
            VALUES (
                :utilisateur_id,
                :ville,
                :pays,
                :latitude,
                :longitude
            )
            ON DUPLICATE KEY UPDATE
                ville = VALUES(ville),
                pays = VALUES(pays),
                latitude = VALUES(latitude),
                longitude = VALUES(longitude)
        ";
		
		$pdo = databaseConnexion();
        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            ':utilisateur_id' => $utilisateurId,
            ':ville' => $ville,
            ':pays' => $pays !== '' ? $pays : null,
            ':latitude' => $latitude,
            ':longitude' => $longitude
        ]);

        echo json_encode([
            'success' => true,
            'message' => 'Votre lieu météo a été enregistré.'
        ]);

    } catch (Throwable $exception) {

        error_log(
            'Erreur enregistrement météo : '
            . $exception->getMessage()
        );

        http_response_code(500);

        echo json_encode([
            'success' => false,
            'message' => 'Impossible d\'enregistrer votre lieu.'
        ]);
    }

    exit;
}

// Récupération du lieu enregistré
$pdo = databaseConnexion();
$stmt = $pdo->prepare("
    SELECT
        ville,
        pays,
        latitude,
        longitude
    FROM preferences
    WHERE utilisateur_id = :utilisateur_id
    LIMIT 1
");

$stmt->execute([
    ':utilisateur_id' => $utilisateurId
]);

$lieu = $stmt->fetch(PDO::FETCH_ASSOC);

$latitude = $lieu ? (float) $lieu['latitude'] : 47.2184;
$longitude = $lieu ? (float) $lieu['longitude'] : -1.5536;

$ville = $lieu
    ? $lieu['ville']
    : 'Nantes';

$pays = $lieu
    ? ($lieu['pays'] ?? '')
    : 'France';

?>
<!DOCTYPE html>
<html lang="fr">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Météo</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 20px;
    font-family: Arial, Helvetica, sans-serif;
    background: #f3f5f9;
    color: #172033;
}

.container {
    max-width: 1000px;
    margin: auto;
}

h1 {
    margin-top: 0;
}

.selection {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 20px;
    padding: 20px;
    background: white;
    border-radius: 12px;
    box-shadow: 0 5px 20px rgba(0,0,0,.04);
}

.selection input {
    flex: 1;
    min-width: 180px;
    padding: 12px;
    border: 1px solid #d9deea;
    border-radius: 7px;
    font-size: 15px;
}

button {
    padding: 12px 18px;
    border: 0;
    border-radius: 7px;
    background: #2563eb;
    color: white;
    font-weight: bold;
    cursor: pointer;
}

button:hover {
    background: #1d4ed8;
}

button:disabled {
    opacity: .5;
    cursor: wait;
}

.resultats {
    width: 100%;
    display: none;
    margin-top: 10px;
}

.resultat {
    width: 100%;
    display: block;
    padding: 12px;
    margin-bottom: 5px;
    background: #f3f5f9;
    color: #172033;
    text-align: left;
    border: 1px solid #e5e7eb;
}

.resultat:hover {
    background: #dbeafe;
}

.message {
    width: 100%;
    color: #64748b;
    font-size: 14px;
}

.succes {
    color: #15803d;
}

.erreur {
    color: #dc2626;
}

.weather {
    padding: 30px 20px;
    border-radius: 15px;
    background: linear-gradient(135deg, #162b4e, #2875a8);
    color: white;
    text-align: center;
}

.city {
    font-size: 25px;
    font-weight: bold;
}

.icon {
    font-size: 65px;
    margin-top: 15px;
}

.temperature {
    font-size: 70px;
    font-weight: bold;
    margin: 10px 0;
}

.description {
    font-size: 20px;
}

.details {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px;
    margin-top: 30px;
}

.detail {
    padding: 20px 10px;
    border-radius: 10px;
    background: rgba(255,255,255,.13);
}

.detail span {
    display: block;
    margin-bottom: 10px;
    font-size: 13px;
    color: #d4e5f5;
}

.detail strong {
    font-size: 20px;
}

.forecast-title {
    margin-top: 35px;
}

.forecast {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: 10px;
    margin-top: 20px;
}

.day {
    padding: 15px 5px;
    border-radius: 10px;
    background: rgba(255,255,255,.13);
}

.day-icon {
    font-size: 28px;
    margin: 10px 0;
}

.day-name {
    font-size: 12px;
}

.day-temp {
    font-size: 14px;
    line-height: 1.7;
}

.status {
    margin-top: 20px;
    font-size: 13px;
    color: #d4e5f5;
}

footer {
    margin-top: 20px;
    text-align: center;
    font-size: 12px;
    color: #64748b;
}

footer a {
    color: #2563eb;
}

/* Prévisions heure par heure */

.hourly-section {
    margin-top: 35px;
    text-align: left;
}

.hourly-section h2 {
    margin-bottom: 15px;
}

.hourly-container {
    display: flex;
    gap: 12px;
    overflow-x: auto;
    padding: 10px 2px 18px;
    scrollbar-width: thin;
    scrollbar-color: rgba(255,255,255,.5) transparent;
}

.hour {
    flex: 0 0 105px;
    padding: 15px 8px;
    border-radius: 12px;
    background: rgba(255,255,255,.13);
    text-align: center;
}

.hour-time {
    font-size: 14px;
    font-weight: bold;
}

.hour-icon {
    font-size: 30px;
    margin: 12px 0;
}

.hour-temperature {
    font-size: 24px;
    font-weight: bold;
}

.hour-description {
    min-height: 32px;
    margin-top: 8px;
    font-size: 12px;
}

.hour-detail {
    margin-top: 10px;
    padding-top: 8px;
    border-top: 1px solid rgba(255,255,255,.15);
    font-size: 11px;
    line-height: 1.8;
    color: #d4e5f5;
}

/* Qualité de l'air */

.air-section {
    margin-top: 35px;
    text-align: left;
}

.air-card {
    padding: 25px;
    border-radius: 15px;
    background: white;
    color: #172033;
    box-shadow: 0 5px 20px rgba(0,0,0,.05);
}

.air-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding: 20px;
    border-radius: 12px;
    background: #f1f5f9;
}

.air-label {
    font-size: 14px;
    color: #64748b;
}

.air-index {
    font-size: 55px;
    font-weight: bold;
    margin: 8px 0;
}

.air-status {
    display: inline-block;
    padding: 7px 12px;
    border-radius: 20px;
    font-weight: bold;
    background: #dcfce7;
    color: #166534;
}

.air-icon {
    font-size: 55px;
}

.air-description {
    margin: 18px 0;
    color: #64748b;
    line-height: 1.6;
}

.air-card h3 {
    margin-top: 25px;
}

.pollutants {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px;
}

.pollutant {
    padding: 15px;
    border-radius: 10px;
    background: #f8fafc;
    border: 1px solid #e5e7eb;
}

.pollutant span {
    display: block;
    font-size: 14px;
    color: #64748b;
}

.pollutant strong {
    display: inline-block;
    margin-top: 8px;
    font-size: 22px;
}

.pollutant small {
    color: #64748b;
}

.air-update {
    margin-top: 20px;
    font-size: 12px;
    color: #64748b;
}

@media(max-width: 650px) {
    .pollutants {
        grid-template-columns: repeat(2, 1fr);
    }

    .air-index {
        font-size: 42px;
    }

    .air-card {
        padding: 15px;
    }
}


@media(max-width: 650px) {
    .hour {
        flex-basis: 95px;
    }
}


@media(max-width: 650px) {

    .forecast {
        grid-template-columns: repeat(4, 1fr);
    }

    .details {
        grid-template-columns: repeat(2, 1fr);
    }

    .temperature {
        font-size: 55px;
    }

}

</style>

</head>

<body>

<div class="container">

    <h1>🌤️ Météo</h1>

    <div class="selection">

        <input
            type="text"
            id="recherche"
            placeholder="Rechercher une ville..."
            autocomplete="off"
        >

        <button type="button" id="boutonRecherche">
            Rechercher
        </button>

        <div class="resultats" id="resultats"></div>

        <div class="message" id="message"></div>

    </div>

    <div class="weather">

        <div class="city" id="city">
            <?= e($ville) ?><?= $pays !== '' ? ', ' . e($pays) : '' ?>
        </div>

        <div class="icon" id="icon">🌤️</div>

        <div class="temperature" id="temperature">--°</div>

        <div class="description" id="description">
            Chargement de la météo...
        </div>

        <div class="details">

            <div class="detail">
                <span>🌡️ Ressenti</span>
                <strong id="feels">--°</strong>
            </div>

            <div class="detail">
                <span>💧 Humidité</span>
                <strong id="humidity">--%</strong>
            </div>

            <div class="detail">
                <span>💨 Vent</span>
                <strong id="wind">-- km/h</strong>
            </div>

        </div>

        <h2 class="forecast-title">
            Prévisions sur 7 jours
        </h2>

        <div class="forecast" id="forecast"></div>

		<div class="hourly-section">

    <h2>🕒 Météo heure par heure</h2>

    <div class="hourly-container" id="hourly"></div>

</div>


        <div class="status" id="status"></div>

    </div>

	<div class="air-section">

    <h2>🌍 Qualité de l'air</h2>

    <div class="air-card">

        <div class="air-header">
            <div>
                <div class="air-label">Indice européen de qualité de l'air</div>
                <div class="air-index" id="airIndex">--</div>
                <div class="air-status" id="airStatus">
                    Chargement...
                </div>
            </div>

            <div class="air-icon" id="airIcon">🌫️</div>
        </div>

        <div class="air-description" id="airDescription"></div>

        <h3>Polluants atmosphériques</h3>

        <div class="pollutants">

            <div class="pollutant">
                <span>PM2.5</span>
                <strong id="pm25">--</strong>
                <small>µg/m³</small>
            </div>

            <div class="pollutant">
                <span>PM10</span>
                <strong id="pm10">--</strong>
                <small>µg/m³</small>
            </div>

            <div class="pollutant">
                <span>NO₂</span>
                <strong id="no2">--</strong>
                <small>µg/m³</small>
            </div>

            <div class="pollutant">
                <span>O₃</span>
                <strong id="ozone">--</strong>
                <small>µg/m³</small>
            </div>

            <div class="pollutant">
                <span>SO₂</span>
                <strong id="so2">--</strong>
                <small>µg/m³</small>
            </div>

            <div class="pollutant">
                <span>CO</span>
                <strong id="co">--</strong>
                <small>µg/m³</small>
            </div>

        </div>

        <div class="air-update" id="airUpdate"></div>

    </div>

</div>


    <footer>
    Données météorologiques fournies par
    <a href="https://open-meteo.com/" target="_blank">
        Open-Meteo
    </a>
    <br>
    Qualité de l'air : Copernicus Atmosphere Monitoring Service (CAMS).

	<a href="generer-cle.php" class="bouton">
    🔑 Gérer mes clés API
</a>

</footer>


</div>

<script>

const csrfToken = <?= json_encode($csrfToken) ?>;

let latitude = <?= json_encode($latitude) ?>;
let longitude = <?= json_encode($longitude) ?>;

const weatherCodes = {
    0: ["Ciel dégagé", "☀️"],
    1: ["Principalement dégagé", "🌤️"],
    2: ["Partiellement nuageux", "⛅"],
    3: ["Couvert", "☁️"],
    45: ["Brouillard", "🌫️"],
    48: ["Brouillard givrant", "🌫️"],
    51: ["Bruine légère", "🌦️"],
    53: ["Bruine modérée", "🌦️"],
    55: ["Bruine forte", "🌧️"],
    61: ["Pluie faible", "🌧️"],
    63: ["Pluie modérée", "🌧️"],
    65: ["Forte pluie", "🌧️"],
    71: ["Neige faible", "🌨️"],
    73: ["Neige modérée", "🌨️"],
    75: ["Forte neige", "❄️"],
    80: ["Averses faibles", "🌦️"],
    81: ["Averses modérées", "🌧️"],
    82: ["Fortes averses", "⛈️"],
    95: ["Orage", "⛈️"],
    96: ["Orage avec grêle", "⛈️"],
    99: ["Orage violent avec grêle", "⛈️"]
};

function getWeatherInfo(code) {
    return weatherCodes[code] || ["Conditions inconnues", "🌤️"];
}

// Recherche des villes
async function rechercherVille() {

    const recherche = document
        .getElementById("recherche")
        .value.trim();

    const resultats = document.getElementById("resultats");
    const message = document.getElementById("message");

    resultats.innerHTML = "";
    resultats.style.display = "none";

    if (recherche.length < 2) {
        message.textContent = "Saisissez au moins 2 caractères.";
        return;
    }

    message.textContent = "Recherche en cours...";

    try {

        const url =
            "https://geocoding-api.open-meteo.com/v1/search" +
            "?name=" + encodeURIComponent(recherche) +
            "&count=10&language=fr&format=json";

        const response = await fetch(url);

        if (!response.ok) {
            throw new Error("Erreur de recherche.");
        }

        const data = await response.json();

        if (!data.results || data.results.length === 0) {
            message.textContent = "Aucune ville trouvée.";
            return;
        }

        message.textContent = "Sélectionnez votre ville :";

        resultats.style.display = "block";

        data.results.forEach(ville => {

            const bouton = document.createElement("button");

            bouton.type = "button";
            bouton.className = "resultat";

            bouton.textContent =
                ville.name +
                (ville.admin1 ? " (" + ville.admin1 + ")" : "") +
                (ville.country ? " - " + ville.country : "");

            bouton.addEventListener("click", () => {
                enregistrerLieu(ville);
            });

            resultats.appendChild(bouton);

        });

    } catch (error) {

        message.textContent = "Erreur lors de la recherche.";

    }
}

// Enregistrement dans MySQL
async function enregistrerLieu(ville) {

    const message = document.getElementById("message");

    message.textContent = "Enregistrement en cours...";

    try {

        const formulaire = new URLSearchParams();

        formulaire.append("csrf_token", csrfToken);
        formulaire.append("ville", ville.name);
        formulaire.append("pays", ville.country || "");
        formulaire.append("latitude", ville.latitude);
        formulaire.append("longitude", ville.longitude);

        const response = await fetch(window.location.href, {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: formulaire.toString()
        });

        const data = await response.json();

        if (!response.ok || !data.success) {
            throw new Error(data.message || "Erreur d'enregistrement.");
        }

        latitude = Number(ville.latitude);
        longitude = Number(ville.longitude);

        document.getElementById("city").textContent =
            ville.name +
            (ville.country ? ", " + ville.country : "");

        document.getElementById("resultats").style.display = "none";

        document.getElementById("recherche").value = "";

        message.textContent = data.message;
        message.className = "message succes";

        await Promise.all([
    chargerMeteo(),
    chargerQualiteAir()
]);


    } catch (error) {

        message.textContent = error.message;
        message.className = "message erreur";

    }
}

// Chargement de la météo
async function chargerMeteo() {

    document.getElementById("status").textContent =
        "Actualisation de la météo...";

    try {

        const url =
    "https://api.open-meteo.com/v1/forecast" +
    "?latitude=" + latitude +
    "&longitude=" + longitude +
    "&current=temperature_2m,relative_humidity_2m,apparent_temperature,weather_code,wind_speed_10m" +
    "&hourly=temperature_2m,apparent_temperature,relative_humidity_2m,precipitation_probability,weather_code,wind_speed_10m" +
    "&daily=weather_code,temperature_2m_max,temperature_2m_min" +
    "&timezone=auto" +
    "&forecast_days=7";


        const response = await fetch(url);

        if (!response.ok) {
            throw new Error("Erreur API météo.");
        }

        const data = await response.json();

        const current = data.current;

        document.getElementById("temperature").textContent =
            Math.round(current.temperature_2m) + "°";

        document.getElementById("feels").textContent =
            Math.round(current.apparent_temperature) + "°";

        document.getElementById("humidity").textContent =
            current.relative_humidity_2m + "%";

        document.getElementById("wind").textContent =
            Math.round(current.wind_speed_10m) + " km/h";

        const info = getWeatherInfo(current.weather_code);

        document.getElementById("description").textContent =
            info[0];

        document.getElementById("icon").textContent =
            info[1];

        // Prévisions sur 7 jours

        const daily = data.daily;

        const jours = [
            "Dimanche",
            "Lundi",
            "Mardi",
            "Mercredi",
            "Jeudi",
            "Vendredi",
            "Samedi"
        ];

        const forecast = document.getElementById("forecast");

        forecast.innerHTML = "";

        for (let i = 0; i < daily.time.length; i++) {

            const date = new Date(daily.time[i] + "T12:00:00");

            const nomJour = i === 0
                ? "Aujourd'hui"
                : jours[date.getDay()];

            const meteo = getWeatherInfo(
                daily.weather_code[i]
            );

            const jour = document.createElement("div");

            jour.className = "day";

            const nom = document.createElement("div");
            nom.className = "day-name";
            nom.textContent = nomJour;

            const icone = document.createElement("div");
            icone.className = "day-icon";
            icone.textContent = meteo[1];

            const temperature = document.createElement("div");
            temperature.className = "day-temp";

            const maxi = document.createElement("strong");
            maxi.textContent =
                Math.round(daily.temperature_2m_max[i]) + "°";

            const mini = document.createElement("div");
            mini.textContent =
                Math.round(daily.temperature_2m_min[i]) + "°";

            temperature.appendChild(maxi);
            temperature.appendChild(mini);

            jour.appendChild(nom);
            jour.appendChild(icone);
            jour.appendChild(temperature);

            forecast.appendChild(jour);
        }

		// Prévisions heure par heure sur 24 heures

const hourly = data.hourly;

const hourlyContainer = document.getElementById("hourly");

hourlyContainer.innerHTML = "";

// Heure actuelle fournie par l'API
const heureActuelle = new Date(data.current.time).getTime();

let compteur = 0;

for (let i = 0; i < hourly.time.length; i++) {

    const heurePrevision = new Date(
        hourly.time[i]
    ).getTime();

    // On ignore les heures déjà passées
    if (heurePrevision < heureActuelle) {
        continue;
    }

    // Maximum 24 prévisions horaires
    if (compteur >= 24) {
        break;
    }

    const date = new Date(hourly.time[i]);

    const heure = date.toLocaleTimeString("fr-FR", {
        hour: "2-digit",
        minute: "2-digit"
    });

    const temperature = Math.round(
        hourly.temperature_2m[i]
    );

    const ressenti = Math.round(
        hourly.apparent_temperature[i]
    );

    const humidite =
        hourly.relative_humidity_2m[i];

    const pluie =
        hourly.precipitation_probability[i];

    const vent = Math.round(
        hourly.wind_speed_10m[i]
    );

    const meteo = getWeatherInfo(
        hourly.weather_code[i]
    );

    // Création de la carte
    const carte = document.createElement("div");

    carte.className = "hour";

    const heureElement = document.createElement("div");
    heureElement.className = "hour-time";
    heureElement.textContent =
        compteur === 0 ? "Maintenant" : heure;

    const icone = document.createElement("div");
    icone.className = "hour-icon";
    icone.textContent = meteo[1];

    const temp = document.createElement("div");
    temp.className = "hour-temperature";
    temp.textContent = temperature + "°";

    const description = document.createElement("div");
    description.className = "hour-description";
    description.textContent = meteo[0];

    const details = document.createElement("div");
    details.className = "hour-detail";

    details.textContent =
        "🌡️ Ressenti : " + ressenti + "°";

    const humiditeElement = document.createElement("div");
    humiditeElement.textContent =
        "💧 Humidité : " + humidite + "%";

    const pluieElement = document.createElement("div");
    pluieElement.textContent =
        "🌧️ Pluie : " + pluie + "%";

    const ventElement = document.createElement("div");
    ventElement.textContent =
        "💨 Vent : " + vent + " km/h";

    details.appendChild(humiditeElement);
    details.appendChild(pluieElement);
    details.appendChild(ventElement);

    carte.appendChild(heureElement);
    carte.appendChild(icone);
    carte.appendChild(temp);
    carte.appendChild(description);
    carte.appendChild(details);

    hourlyContainer.appendChild(carte);

    compteur++;
}


        document.getElementById("status").textContent =
            "Dernière mise à jour : " +
            new Date().toLocaleTimeString("fr-FR");

    } catch (error) {

        document.getElementById("status").textContent =
            "Impossible de récupérer la météo.";

        console.error(error);

    }
}

// =====================================
// QUALITÉ DE L'AIR
// =====================================

async function chargerQualiteAir() {

    const status = document.getElementById("airStatus");
    const index = document.getElementById("airIndex");
    const icon = document.getElementById("airIcon");

    try {

        const url =
            "https://air-quality-api.open-meteo.com/v1/air-quality" +
            "?latitude=" + latitude +
            "&longitude=" + longitude +
            "&current=european_aqi,pm2_5,pm10,nitrogen_dioxide,ozone,sulphur_dioxide,carbon_monoxide" +
            "&timezone=auto";

        const response = await fetch(url);

        if (!response.ok) {
            throw new Error("Erreur API qualité de l'air.");
        }

        const data = await response.json();

        if (!data.current) {
            throw new Error("Données de qualité de l'air indisponibles.");
        }

        const air = data.current;

        const aqi = air.european_aqi;

		if (aqi === null || aqi === undefined || !Number.isFinite(Number(aqi))) {
    throw new Error("Indice européen indisponible.");
}


        // Classification européenne
        let niveau;
        let couleur;
        let icone;
        let description;

        if (aqi <= 20) {

            niveau = "Bon";
            couleur = "#dcfce7";
            icone = "🟢";
            description = "La qualité de l'air est bonne. Les conditions sont favorables aux activités en extérieur.";

        } else if (aqi <= 40) {

            niveau = "Correct";
            couleur = "#d9f99d";
            icone = "🟢";
            description = "La qualité de l'air est globalement satisfaisante.";

        } else if (aqi <= 60) {

            niveau = "Modéré";
            couleur = "#fef3c7";
            icone = "🟡";
            description = "La qualité de l'air est modérée. Certaines personnes sensibles peuvent ressentir une gêne.";

        } else if (aqi <= 80) {

            niveau = "Mauvais";
            couleur = "#fed7aa";
            icone = "🟠";
            description = "La qualité de l'air est dégradée. Les personnes sensibles devraient limiter les efforts prolongés en extérieur.";

        } else if (aqi <= 100) {

            niveau = "Très mauvais";
            couleur = "#fecaca";
            icone = "🔴";
            description = "La qualité de l'air est très mauvaise. Il est conseillé de limiter les activités physiques en extérieur.";

        } else {

            niveau = "Extrêmement mauvais";
            couleur = "#e9d5ff";
            icone = "🟣";
            description = "La pollution atmosphérique est extrêmement élevée. Évitez les activités physiques en extérieur.";

        }

        // Affichage de l'indice
        index.textContent = Math.round(aqi);

        status.textContent = niveau;
        status.style.backgroundColor = couleur;
        status.style.color = "#172033";

        icon.textContent = icone;

        document.getElementById("airDescription").textContent =
            description;

        // Affichage des polluants
        function afficherPolluant(id, valeur) {

            document.getElementById(id).textContent =
                valeur !== null && valeur !== undefined
                    ? Number(valeur).toFixed(1)
                    : "N/D";

        }

        afficherPolluant("pm25", air.pm2_5);
        afficherPolluant("pm10", air.pm10);
        afficherPolluant("no2", air.nitrogen_dioxide);
        afficherPolluant("ozone", air.ozone);
        afficherPolluant("so2", air.sulphur_dioxide);
        afficherPolluant("co", air.carbon_monoxide);

        document.getElementById("airUpdate").textContent =
            "Données atmosphériques modélisées par Copernicus CAMS. " +
            "Dernière actualisation : " +
            new Date().toLocaleTimeString("fr-FR");

    } catch (error) {

        status.textContent = "Indisponible";

        index.textContent = "--";

        icon.textContent = "⚠️";

        document.getElementById("airDescription").textContent =
            "Impossible de récupérer les données de qualité de l'air.";

        console.error("Erreur qualité de l'air :", error);

    }
}


// Événements de recherche
document.getElementById("boutonRecherche")
    .addEventListener("click", rechercherVille);

document.getElementById("recherche")
    .addEventListener("keydown", event => {

        if (event.key === "Enter") {
            event.preventDefault();
            rechercherVille();
        }

    });

// Chargement initial
chargerMeteo();
chargerQualiteAir();

// Actualisation toutes les 15 minutes
setInterval(() => {
    chargerMeteo();
    chargerQualiteAir();
}, 15 * 60 * 1000);


</script>

</body>
</html>
