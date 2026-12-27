<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once __DIR__ . '/../../lib/database.php';
require_once '/var/www/compte/config/database.php';
require_once '/var/www/compte/config/services.php';

// Réponse JSON
function reponse(int $code, array $donnees): never
{
    http_response_code($code);

    echo json_encode(
        $donnees,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    exit;
}

// Vérification de la méthode HTTP
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');

    reponse(405, [
        'success' => false,
        'message' => 'Méthode non autorisée.'
    ]);
}

// Récupération de la clé API
$headers = function_exists('getallheaders')
    ? getallheaders()
    : [];

$authorization = $headers['Authorization']
    ?? $headers['authorization']
    ?? $_SERVER['HTTP_AUTHORIZATION']
    ?? '';

if (!preg_match('/^Bearer\s+([a-zA-Z0-9_-]+)$/', $authorization, $matches)) {
    reponse(401, [
        'success' => false,
        'message' => 'Clé API manquante ou invalide.'
    ]);
}

$cleApi = $matches[1];
$cleHash = hash('sha256', $cleApi);

try {

    // Connexion à la base météo
    $pdoMeteo = databaseConnexion();

    // Recherche de la clé
    $stmt = $pdoMeteo->prepare("
        SELECT
            id,
            utilisateur_id,
            nom
        FROM api_keys
        WHERE cle_hash = :cle_hash
        AND active = 1
        LIMIT 1
    ");

    $stmt->execute([
        ':cle_hash' => $cleHash
    ]);

    $api = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$api) {
        reponse(401, [
            'success' => false,
            'message' => 'Clé API invalide ou désactivée.'
        ]);
    }

    $utilisateurId = (int) $api['utilisateur_id'];

    // Vérification des autorisations du compte
    $autorise = utilisateurAAccesService(
        $pdo,
        $utilisateurId,
        'meteo'
    );

    if (!$autorise) {
        reponse(403, [
            'success' => false,
            'message' => 'Accès au service météo non autorisé.'
        ]);
    }

    // Mise à jour de la dernière utilisation
    $stmt = $pdoMeteo->prepare("
        UPDATE api_keys
        SET derniere_utilisation = NOW()
        WHERE id = :id
    ");

    $stmt->execute([
        ':id' => $api['id']
    ]);

    // Récupération du lieu de l'utilisateur
    $stmt = $pdoMeteo->prepare("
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

    if (!$lieu) {
        reponse(404, [
            'success' => false,
            'message' => 'Aucun lieu météo enregistré.'
        ]);
    }

    $latitude = (float) $lieu['latitude'];
    $longitude = (float) $lieu['longitude'];

    // Vérification des coordonnées
    if (
        !is_finite($latitude)
        || !is_finite($longitude)
        || $latitude < -90
        || $latitude > 90
        || $longitude < -180
        || $longitude > 180
    ) {
        reponse(500, [
            'success' => false,
            'message' => 'Coordonnées géographiques invalides.'
        ]);
    }

    // Fonction de récupération des données externes
    function recupererApi(string $url): array
    {
        $curl = curl_init($url);

        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json'
            ]
        ]);

        $resultat = curl_exec($curl);

        $httpCode = (int) curl_getinfo(
            $curl,
            CURLINFO_HTTP_CODE
        );

        $erreur = curl_error($curl);

        curl_close($curl);

        if (
            $resultat === false
            || $httpCode !== 200
        ) {
            error_log(
                'Erreur API externe : '
                . $erreur
                . ' HTTP : '
                . $httpCode
            );

            throw new RuntimeException(
                'Service météorologique indisponible.'
            );
        }

        $donnees = json_decode(
            $resultat,
            true
        );

        if (!is_array($donnees)) {
            throw new RuntimeException(
                'Réponse JSON invalide.'
            );
        }

        return $donnees;
    }

    // Coordonnées communes
    $coordonnees =
        '?latitude=' . rawurlencode((string) $latitude)
        . '&longitude=' . rawurlencode((string) $longitude);

    // API météo
    $urlMeteo =
        'https://api.open-meteo.com/v1/forecast'
        . $coordonnees
        . '&current=temperature_2m,relative_humidity_2m,apparent_temperature,weather_code,wind_speed_10m'
        . '&hourly=temperature_2m,apparent_temperature,relative_humidity_2m,precipitation_probability,weather_code,wind_speed_10m'
        . '&daily=weather_code,temperature_2m_max,temperature_2m_min'
        . '&timezone=auto'
        . '&forecast_days=7';

    // API qualité de l'air
    $urlAir =
        'https://air-quality-api.open-meteo.com/v1/air-quality'
        . $coordonnees
        . '&current=european_aqi,pm2_5,pm10,nitrogen_dioxide,ozone,sulphur_dioxide,carbon_monoxide'
        . '&timezone=auto';

    // Récupération simultanée des données
    $meteo = recupererApi($urlMeteo);
    $air = recupererApi($urlAir);

    // Réponse finale
    reponse(200, [

        'success' => true,

        'api' => [
            'version' => '1.0',
            'service' => 'Meteo Partitions'
        ],

        'lieu' => [
            'ville' => $lieu['ville'],
            'pays' => $lieu['pays'],
            'latitude' => $latitude,
            'longitude' => $longitude
        ],

        'meteo' => $meteo,

        'qualite_air' => $air,

        'mise_a_jour' => date('c')

    ]);

} catch (Throwable $exception) {

    error_log(
        'Erreur API météo : '
        . $exception->getMessage()
    );

    reponse(502, [
        'success' => false,
        'message' => 'Impossible de récupérer les données météo.'
    ]);
}
