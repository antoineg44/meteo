<?php
// index.php
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Météo en direct</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: linear-gradient(135deg, #162b4e, #2875a8);
    color: white;
    min-height: 100vh;
    padding: 30px 15px;
}

.container {
    max-width: 900px;
    margin: auto;
}

h1 {
    text-align: center;
    font-size: 32px;
    margin-bottom: 10px;
}

.subtitle {
    text-align: center;
    color: #d4e5f5;
    margin-bottom: 30px;
}

.weather {
    background: rgba(255,255,255,0.12);
    border-radius: 20px;
    padding: 30px;
    text-align: center;
    backdrop-filter: blur(10px);
    box-shadow: 0 10px 30px rgba(0,0,0,0.2);
}

.city {
    font-size: 25px;
    font-weight: bold;
}

.temperature {
    font-size: 75px;
    font-weight: bold;
    margin: 15px 0;
}

.description {
    font-size: 21px;
}

.icon {
    font-size: 65px;
}

.details {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px;
    margin-top: 30px;
}

.detail {
    background: rgba(255,255,255,0.12);
    padding: 20px 10px;
    border-radius: 12px;
}

.detail span {
    display: block;
    font-size: 14px;
    color: #d4e5f5;
    margin-bottom: 8px;
}

.detail strong {
    font-size: 20px;
}

.forecast-title {
    margin-top: 35px;
    font-size: 23px;
}

.forecast {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: 10px;
    margin-top: 15px;
}

.day {
    background: rgba(255,255,255,0.12);
    padding: 15px 5px;
    border-radius: 12px;
    text-align: center;
}

.day-icon {
    font-size: 30px;
    margin: 10px 0;
}

.day-name {
    font-size: 13px;
}

.day-temp {
    font-size: 14px;
    margin-top: 8px;
}

.status {
    text-align: center;
    margin: 20px;
    color: #d4e5f5;
}

button {
    background: white;
    color: #22527c;
    border: none;
    padding: 12px 20px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 15px;
    margin-top: 20px;
}

button:hover {
    background: #dceeff;
}

footer {
    text-align: center;
    margin-top: 30px;
    font-size: 12px;
    color: #d4e5f5;
}

footer a {
    color: white;
}

@media(max-width: 650px) {
    .details {
        grid-template-columns: repeat(2, 1fr);
    }

    .forecast {
        grid-template-columns: repeat(4, 1fr);
    }

    .temperature {
        font-size: 60px;
    }

    .weather {
        padding: 20px 12px;
    }
}
</style>
</head>

<body>

<div class="container">

    <h1>🌤️ Météo en direct</h1>
    <div class="subtitle">Consultez la météo et les prévisions</div>

    <div class="weather">

        <div class="city" id="city">Recherche de votre position...</div>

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

        <h2 class="forecast-title">Prévisions sur 7 jours</h2>

        <div class="forecast" id="forecast"></div>

        <button onclick="getLocation()">
            📍 Actualiser ma position
        </button>

        <div class="status" id="status"></div>

    </div>

    <footer>
        Données météo fournies gratuitement par
        <a href="https://open-meteo.com/" target="_blank">
            Open-Meteo
        </a>
    </footer>

</div>

<script>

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

function getLocation() {

    document.getElementById("status").textContent =
        "Récupération de votre position...";

    if (navigator.geolocation) {

        navigator.geolocation.getCurrentPosition(

            position => {
                loadWeather(
                    position.coords.latitude,
                    position.coords.longitude
                );
            },

            () => {
                document.getElementById("status").textContent =
                    "Position non disponible. Affichage de Nantes.";

                loadWeather(47.2184, -1.5536);
            },

            { timeout: 10000 }
        );

    } else {
        loadWeather(47.2184, -1.5536);
    }
}

async function loadWeather(latitude, longitude) {

    try {

        const url =
            `https://api.open-meteo.com/v1/forecast` +
            `?latitude=${latitude}` +
            `&longitude=${longitude}` +
            `&current=temperature_2m,relative_humidity_2m,apparent_temperature,weather_code,wind_speed_10m` +
            `&daily=weather_code,temperature_2m_max,temperature_2m_min` +
            `&timezone=auto` +
            `&forecast_days=7`;

        const response = await fetch(url);

        if (!response.ok) {
            throw new Error("Erreur API météo");
        }

        const data = await response.json();

        // Météo actuelle
        const current = data.current;

        document.getElementById("temperature").textContent =
            Math.round(current.temperature_2m) + "°";

        document.getElementById("feels").textContent =
            Math.round(current.apparent_temperature) + "°";

        document.getElementById("humidity").textContent =
            current.relative_humidity_2m + "%";

        document.getElementById("wind").textContent =
            current.wind_speed_10m + " km/h";

        const info = getWeatherInfo(current.weather_code);

        document.getElementById("description").textContent =
            info[0];

        document.getElementById("icon").textContent =
            info[1];

        // Prévisions
        const daily = data.daily;

        let html = "";

        const days = [
            "Dimanche", "Lundi", "Mardi",
            "Mercredi", "Jeudi", "Vendredi", "Samedi"
        ];

        for (let i = 0; i < daily.time.length; i++) {

            const date = new Date(daily.time[i] + "T12:00:00");

            const dayName = i === 0
                ? "Aujourd'hui"
                : days[date.getDay()];

            const weather = getWeatherInfo(
                daily.weather_code[i]
            );

            html += `
                <div class="day">
                    <div class="day-name">${dayName}</div>
                    <div class="day-icon">${weather[1]}</div>
                    <div class="day-temp">
                        <strong>${Math.round(daily.temperature_2m_max[i])}°</strong>
                        <br>
                        ${Math.round(daily.temperature_2m_min[i])}°
                    </div>
                </div>
            `;
        }

        document.getElementById("forecast").innerHTML = html;

        // Recherche du nom de la ville
        await getCityName(latitude, longitude);

        document.getElementById("status").textContent =
            "Dernière mise à jour : " +
            new Date().toLocaleTimeString("fr-FR");

    } catch (error) {

        document.getElementById("status").textContent =
            "Impossible de récupérer les données météo. Réessayez.";

        console.error(error);
    }
}

async function getCityName(latitude, longitude) {

    try {

        const url =
            `https://geocoding-api.open-meteo.com/v1/reverse` +
            `?latitude=${latitude}&longitude=${longitude}&language=fr`;

        const response = await fetch(url);
        const data = await response.json();

        // Le service de géocodage inversé n'étant pas
        // nécessaire ici, on utilise une recherche de ville
        // si elle est disponible.

        document.getElementById("city").textContent =
            data.results?.[0]?.name || "Météo locale";

    } catch (error) {

        document.getElementById("city").textContent =
            "Météo locale";
    }
}

// Chargement initial
getLocation();

// Actualisation automatique toutes les 15 minutes
setInterval(getLocation, 15 * 60 * 1000);

</script>

</body>
</html>
