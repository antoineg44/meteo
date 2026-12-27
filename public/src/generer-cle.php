<?php
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');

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

require_once __DIR__ . '/../../lib/database.php';
require_once '/var/www/compte/config/database.php';
require_once '/var/www/compte/config/services.php';

// =============================================
// AUTHENTIFICATION
// =============================================

if (!isset($_SESSION['utilisateur_id'])) {
    header('Location: connexion.php');
    exit;
}

$utilisateurId = (int) $_SESSION['utilisateur_id'];

if ($utilisateurId <= 0) {
    http_response_code(401);
    exit('Connexion requise.');
}

// =============================================
// AUTORISATIONS
// =============================================

try {

    $autorise = utilisateurAAccesService(
        $pdo,
        $utilisateurId,
        'meteo'
    );

} catch (Throwable $exception) {

    error_log(
        'Erreur autorisation API météo : '
        . $exception->getMessage()
    );

    http_response_code(500);
    exit('Impossible de vérifier vos autorisations.');

}

if (!$autorise) {
    http_response_code(403);
    exit('Accès non autorisé.');
}

// =============================================
// CONNEXION BASE MÉTÉO
// =============================================

try {

    $pdoMeteo = databaseConnexion();

} catch (Throwable $exception) {

    error_log(
        'Erreur connexion base météo : '
        . $exception->getMessage()
    );

    http_response_code(500);
    exit('Impossible de contacter la base météo.');

}

// =============================================
// FONCTIONS
// =============================================

function e(string $valeur): string
{
    return htmlspecialchars(
        $valeur,
        ENT_QUOTES,
        'UTF-8'
    );
}

function rediriger(): never
{
    header('Location: generer-cle.php');
    exit;
}

// =============================================
// PROTECTION CSRF
// =============================================

$csrfToken = $_SESSION['csrf_token'] ?? '';

if (!is_string($csrfToken) || $csrfToken === '') {

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $csrfToken = $_SESSION['csrf_token'];
}

// =============================================
// MESSAGE TEMPORAIRE
// =============================================

$message = $_SESSION['api_message'] ?? null;

unset($_SESSION['api_message']);

// Clé affichée uniquement après sa création
$nouvelleCle = $_SESSION['nouvelle_cle_api'] ?? null;

unset($_SESSION['nouvelle_cle_api']);

// =============================================
// TRAITEMENT DES FORMULAIRES
// =============================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token)
        || !hash_equals($csrfToken, $token)
    ) {
        http_response_code(403);
        exit('Jeton de sécurité invalide.');
    }

    $action = $_POST['action'] ?? '';

    try {

        // -------------------------------------
        // CRÉATION D'UNE CLÉ
        // -------------------------------------

        if ($action === 'creer') {

            $nom = trim((string) ($_POST['nom'] ?? ''));

            if (
                $nom === ''
                || mb_strlen($nom) > 100
            ) {
                throw new RuntimeException(
                    'Le nom doit contenir entre 1 et 100 caractères.'
                );
            }

            // Limite à 10 clés par utilisateur
            $stmt = $pdoMeteo->prepare("
                SELECT COUNT(*)
                FROM api_keys
                WHERE utilisateur_id = :utilisateur_id
            ");

            $stmt->execute([
                ':utilisateur_id' => $utilisateurId
            ]);

            $nombreCles = (int) $stmt->fetchColumn();

            if ($nombreCles >= 10) {
                throw new RuntimeException(
                    'Vous avez atteint la limite de 10 clés API.'
                );
            }

            // Génération de la clé
            $cle = 'meteo_' . bin2hex(random_bytes(32));

            // Seul le hash est enregistré
            $hash = hash('sha256', $cle);

            $stmt = $pdoMeteo->prepare("
                INSERT INTO api_keys (
                    utilisateur_id,
                    nom,
                    cle_hash
                )
                VALUES (
                    :utilisateur_id,
                    :nom,
                    :cle_hash
                )
            ");

            $stmt->execute([
                ':utilisateur_id' => $utilisateurId,
                ':nom' => $nom,
                ':cle_hash' => $hash
            ]);

            // Conservation temporaire pour affichage unique
            $_SESSION['nouvelle_cle_api'] = [
                'cle' => $cle,
                'nom' => $nom
            ];

            $_SESSION['api_message'] = [
                'type' => 'succes',
                'texte' => 'Votre clé API a été créée.'
            ];

        }

        // -------------------------------------
        // ACTIVATION / DÉSACTIVATION
        // -------------------------------------

        elseif ($action === 'basculer') {

            $id = filter_var(
                $_POST['id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$id || $id <= 0) {
                throw new RuntimeException('Identifiant invalide.');
            }

            $stmt = $pdoMeteo->prepare("
                UPDATE api_keys
                SET active = IF(active = 1, 0, 1)
                WHERE id = :id
                AND utilisateur_id = :utilisateur_id
            ");

            $stmt->execute([
                ':id' => $id,
                ':utilisateur_id' => $utilisateurId
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException(
                    'Clé API introuvable.'
                );
            }

            $_SESSION['api_message'] = [
                'type' => 'succes',
                'texte' => 'État de la clé API modifié.'
            ];

        }

        // -------------------------------------
        // SUPPRESSION
        // -------------------------------------

        elseif ($action === 'supprimer') {

            $id = filter_var(
                $_POST['id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$id || $id <= 0) {
                throw new RuntimeException('Identifiant invalide.');
            }

            $stmt = $pdoMeteo->prepare("
                DELETE FROM api_keys
                WHERE id = :id
                AND utilisateur_id = :utilisateur_id
            ");

            $stmt->execute([
                ':id' => $id,
                ':utilisateur_id' => $utilisateurId
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException(
                    'Clé API introuvable.'
                );
            }

            $_SESSION['api_message'] = [
                'type' => 'succes',
                'texte' => 'Votre clé API a été supprimée.'
            ];

        }

        else {

            throw new RuntimeException(
                'Action non reconnue.'
            );

        }

    } catch (RuntimeException $exception) {

        $_SESSION['api_message'] = [
            'type' => 'erreur',
            'texte' => $exception->getMessage()
        ];

    } catch (Throwable $exception) {

        error_log(
            'Erreur gestion clés API : '
            . $exception->getMessage()
        );

        $_SESSION['api_message'] = [
            'type' => 'erreur',
            'texte' => 'Une erreur est survenue.'
        ];

    }

    rediriger();
}

// =============================================
// RÉCUPÉRATION DES CLÉS DE L'UTILISATEUR
// =============================================

$stmt = $pdoMeteo->prepare("
    SELECT
        id,
        nom,
        active,
        date_creation,
        derniere_utilisation
    FROM api_keys
    WHERE utilisateur_id = :utilisateur_id
    ORDER BY date_creation DESC
");

$stmt->execute([
    ':utilisateur_id' => $utilisateurId
]);

$cles = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="fr">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Gestion des clés API | Météo</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 25px;
    background: #f3f5f9;
    color: #172033;
    font-family: Arial, Helvetica, sans-serif;
}

.container {
    width: 100%;
    max-width: 1000px;
    margin: auto;
}

h1 {
    margin-top: 0;
}

h2 {
    margin-top: 0;
}

.carte {
    margin-bottom: 20px;
    padding: 25px;
    background: white;
    border-radius: 12px;
    box-shadow: 0 5px 20px rgba(0,0,0,.04);
}

.description {
    color: #64748b;
    line-height: 1.6;
}

input[type="text"] {
    width: 100%;
    padding: 13px;
    margin: 10px 0;
    border: 1px solid #d9deea;
    border-radius: 7px;
    font-size: 15px;
}

button,
.bouton {
    display: inline-block;
    padding: 10px 15px;
    border: 0;
    border-radius: 7px;
    background: #2563eb;
    color: white;
    font-weight: bold;
    text-decoration: none;
    cursor: pointer;
}

button:hover,
.bouton:hover {
    opacity: .85;
}

.bouton-secondaire {
    background: #64748b;
}

.bouton-danger {
    background: #dc2626;
}

.bouton-vert {
    background: #15803d;
}

.message {
    margin-bottom: 20px;
    padding: 15px;
    border-radius: 8px;
    line-height: 1.5;
}

.succes {
    background: #dcfce7;
    color: #166534;
}

.erreur {
    background: #fee2e2;
    color: #991b1b;
}

.cle-generee {
    padding: 20px;
    margin-bottom: 20px;
    border: 2px solid #16a34a;
    border-radius: 10px;
    background: #f0fdf4;
}

.cle-generee code {
    display: block;
    padding: 15px;
    margin: 15px 0;
    overflow-wrap: anywhere;
    background: white;
    border: 1px solid #bbf7d0;
    border-radius: 6px;
    font-size: 14px;
}

.avertissement {
    color: #991b1b;
    font-size: 13px;
    line-height: 1.5;
}

.liste-cles {
    display: grid;
    gap: 15px;
}

.cle {
    padding: 20px;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
}

.cle-header {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
}

.cle-nom {
    font-size: 18px;
    font-weight: bold;
}

.badge {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

.badge-active {
    background: #dcfce7;
    color: #166534;
}

.badge-inactive {
    background: #fee2e2;
    color: #991b1b;
}

.informations {
    margin: 15px 0;
    color: #64748b;
    font-size: 13px;
    line-height: 1.8;
}

.actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.actions form {
    margin: 0;
}

.vide {
    padding: 25px;
    text-align: center;
    color: #64748b;
    background: #f8fafc;
    border-radius: 8px;
}

.documentation {
    padding: 15px;
    background: #f8fafc;
    border-radius: 8px;
    overflow-wrap: anywhere;
}

.documentation code {
    color: #2563eb;
}

@media(max-width: 600px) {

    body {
        padding: 12px;
    }

    .carte {
        padding: 18px;
    }

    .cle-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .actions button {
        font-size: 12px;
    }

}

</style>

</head>

<body>

<div class="container">

    <h1>🔑 Gestion des clés API</h1>

    <p class="description">
        Gérez les clés permettant à vos applications
        d'accéder à votre service météo.
    </p>

    <a href="index.php" class="bouton bouton-secondaire">
        ← Retour à la météo
    </a>

    <br><br>

    <?php if ($message): ?>

        <div class="message <?= e($message['type']) ?>">
            <?= e($message['texte']) ?>
        </div>

    <?php endif; ?>


    <?php if ($nouvelleCle): ?>

        <div class="cle-generee">

            <h2>✅ Votre clé API a été créée</h2>

            <p>
                Nom : <strong><?= e($nouvelleCle['nom']) ?></strong>
            </p>

            <p>
                Voici votre clé API :
            </p>

            <code id="cleApi"><?= e($nouvelleCle['cle']) ?></code>

            <button
                type="button"
                onclick="copierCle()"
            >
                📋 Copier la clé
            </button>

            <p class="avertissement">
                ⚠️ Attention : cette clé ne sera plus affichée
                après avoir quitté cette page.
                Conservez-la dans un endroit sécurisé.
            </p>

        </div>

    <?php endif; ?>


    <!-- CRÉATION D'UNE CLÉ -->

    <section class="carte">

        <h2>➕ Créer une nouvelle clé API</h2>

        <p class="description">
            Créez une clé pour une application, un site Internet
            ou un autre service.
        </p>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($csrfToken) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="creer"
            >

            <label for="nom">
                Nom de votre application
            </label>

            <input
                type="text"
                id="nom"
                name="nom"
                maxlength="100"
                placeholder="Exemple : Application Android"
                required
            >

            <button type="submit">
                Générer une clé API
            </button>

        </form>

        <p class="description">
            Maximum : 10 clés API par utilisateur.
        </p>

    </section>


    <!-- LISTE DES CLÉS -->

    <section class="carte">

        <h2>📋 Mes clés API</h2>

        <?php if (empty($cles)): ?>

            <div class="vide">
                Vous n'avez pas encore créé de clé API.
            </div>

        <?php else: ?>

            <div class="liste-cles">

                <?php foreach ($cles as $cle): ?>

                    <article class="cle">

                        <div class="cle-header">

                            <div class="cle-nom">
                                <?= e($cle['nom']) ?>
                            </div>

                            <?php if ((int) $cle['active'] === 1): ?>

                                <span class="badge badge-active">
                                    Active
                                </span>

                            <?php else: ?>

                                <span class="badge badge-inactive">
                                    Désactivée
                                </span>

                            <?php endif; ?>

                        </div>

                        <div class="informations">

                            <div>
                                Identifiant : #<?= (int) $cle['id'] ?>
                            </div>

                            <div>
                                Création :
                                <?= e($cle['date_creation']) ?>
                            </div>

                            <div>
                                Dernière utilisation :

                                <?php if ($cle['derniere_utilisation']): ?>

                                    <?= e($cle['derniere_utilisation']) ?>

                                <?php else: ?>

                                    Jamais utilisée

                                <?php endif; ?>

                            </div>

                        </div>

                        <div class="actions">

                            <!-- ACTIVATION / DÉSACTIVATION -->

                            <form method="POST">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e($csrfToken) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="basculer"
                                >

                                <input
                                    type="hidden"
                                    name="id"
                                    value="<?= (int) $cle['id'] ?>"
                                >

                                <?php if ((int) $cle['active'] === 1): ?>

                                    <button
                                        type="submit"
                                        class="bouton-secondaire"
                                    >
                                        Désactiver
                                    </button>

                                <?php else: ?>

                                    <button
                                        type="submit"
                                        class="bouton-vert"
                                    >
                                        Activer
                                    </button>

                                <?php endif; ?>

                            </form>


                            <!-- SUPPRESSION -->

                            <form
                                method="POST"
                                onsubmit="return confirm('Voulez-vous vraiment supprimer cette clé API ? Cette opération est définitive.');"
                            >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e($csrfToken) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="supprimer"
                                >

                                <input
                                    type="hidden"
                                    name="id"
                                    value="<?= (int) $cle['id'] ?>"
                                >

                                <button
                                    type="submit"
                                    class="bouton-danger"
                                >
                                    Supprimer
                                </button>

                            </form>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>


    <!-- DOCUMENTATION -->

    <section class="carte">

        <h2>📖 Utilisation de votre API</h2>

        <p class="description">
            Votre adresse API :
        </p>

        <div class="documentation">
            <code>
                https://meteo.partitions.ovh/api/v1/meteo.php
            </code>
        </div>

        <p class="description">
            Pour utiliser votre clé, ajoutez l'en-tête HTTP :
        </p>

        <div class="documentation">
            <code>
                Authorization: Bearer VOTRE_CLE_API
            </code>
        </div>

        <p class="description">
            Les données retournées sont au format JSON
            et comprennent la météo actuelle, les prévisions
            horaires, les prévisions sur 7 jours et la qualité
            de l'air.
        </p>

    </section>

</div>

<script>

function copierCle() {

    const cle = document.getElementById("cleApi").textContent;

    navigator.clipboard.writeText(cle)
        .then(() => {
            alert("Clé API copiée dans le presse-papiers.");
        })
        .catch(() => {
            alert("Impossible de copier automatiquement la clé.");
        });

}

</script>

</body>
</html>
