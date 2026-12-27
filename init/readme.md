# Problème de génération de certificat :
sudo certbot certonly --manual --preferred-challenges dns -d invitation.partitions.ovh

Dans la zone DNS de ton domaine OVH, ajoute un enregistrement :
Champ               Valeur
Type	            TXT
Sous-domaine	    _acme-challenge.invitation
Zone text           xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx

relancer ensuite le script

```sh
sudo install -d -o root -g www-data -m 0750 /etc/invitation
sudo install -o root -g www-data -m 0640 init/database.example.php /etc/invitation/database.php
sudo editor /etc/invitation/database.php
```


# Stockage des meteos

L'application stocke les meteos dans `/var/www/meteo/public/src/data`.
Ce chemin est calculé à partir de `public/src/storage.php` et suit donc le
projet s'il est déplacé. Le dossier doit être accessible en écriture à
`www-data`. Il contient les meteos et ne doit pas être supprimé lors d'un
déploiement.

Pour corriger une installation existante sans effacer les données :

```sh
sudo install -d -o www-data -g meteo -m 0750 /var/www/meteo/public/src/data
sudo chown -R www-data:meteo /var/www/meteo/public/src/data
sudo find /var/www/meteo/public/src/data -type d -exec chmod 0750 {} +
sudo find /var/www/meteo/public/src/data -type f -exec chmod 0640 {} +
```

Le fichier Apache de ce dépôt interdit l'accès HTTP direct à ce dossier.
Pour appliquer sa nouvelle configuration à une installation existante :

```sh
sudo install -o root -g root -m 0644 init/meteo.partitions.ovh-le-ssl.conf /etc/apache2/sites-available/meteo.partitions.ovh-le-ssl.conf
sudo apache2ctl configtest && sudo systemctl reload apache2
```

Si l'erreur persiste, consulter
`/var/log/apache2/meteo.partitions.ovh-error.log` pour connaître sa cause.
