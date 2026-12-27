# Exemple API avec javascript :
```js
async function recupererMeteo() {

    const response = await fetch(
        "https://meteo.partitions.ovh/api/v1/meteo.php",
        {
            headers: {
                "Authorization": "Bearer TA_CLE_API"
            }
        }
    );

    const data = await response.json();

    if (!data.success) {
        console.error(data.message);
        return;
    }

    console.log("Ville :", data.lieu.ville);

    console.log(
        "Température :",
        data.meteo.current.temperature_2m
    );

    console.log(
        "Humidité :",
        data.meteo.current.relative_humidity_2m
    );

    console.log(
        "Indice qualité air :",
        data.qualite_air.current.european_aqi
    );
}

recupererMeteo();
```


# Exemple API avec PHP :

```php
<?php

$cleApi = 'TA_CLE_API';

$curl = curl_init(
    'https://meteo.partitions.ovh/api/v1/meteo.php'
);

curl_setopt_array($curl, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $cleApi,
        'Accept: application/json'
    ],
    CURLOPT_TIMEOUT => 20
]);

$resultat = curl_exec($curl);

curl_close($curl);

$data = json_decode($resultat, true);

if ($data['success'] ?? false) {

    echo 'Ville : ' . htmlspecialchars($data['lieu']['ville']);

    echo '<br>Température : '
        . $data['meteo']['current']['temperature_2m']
        . ' °C';

    echo '<br>Qualité de l\'air : '
        . $data['qualite_air']['current']['european_aqi'];

}
```

# Authentification
GET /api/meteo.php HTTP/1.1
Host: exemple.fr
Authorization: Bearer VOTRE_CLE_API
Accept: application/json


# Structure des données retournées :
```json
{
    "success": true,
    "api": {
        "version": "1.0",
        "service": "Meteo Partitions"
    },
    "utilisateur": {
        "id": 12
    },
    "lieu": {
        "ville": "Nantes",
        "pays": "France",
        "latitude": 47.2184,
        "longitude": -1.5536
    },
    "meteo": {
        "current": {},
        "hourly": {},
        "daily": {}
    },
    "qualite_air": {
        "current": {}
    },
    "mise_a_jour": "2026-12-27T13:00:00+01:00"
}

```