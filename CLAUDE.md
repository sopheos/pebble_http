# CLAUDE.md — pebble_http

Ce fichier guide Claude Code quand il **maintient** cette librairie. Pour l'**utiliser** depuis un projet, voir le skill [`skills/pebble-http/`](skills/pebble-http/SKILL.md).

## Rôle

`sopheos/pebble_http`, namespace `Pebble\Http\`, PHP >= 8.2 (constantes déclarées dans un trait, `HttpStatusTrait`). Dépendances runtime : `psr/http-message`, `psr/http-factory`, `nyholm/psr7`. La lib fournit :
- `Request`, un instantané des superglobales ;
- `Response`, un builder mutable (en-têtes, cookies, redirect, CORS, cache, corps PSR-7) qui émet lui-même via `header()`/`echo` ;
- `Session`, une surcouche de `$_SESSION` avec données flash et temporaires ;
- une famille de `ResponseException`, une par statut HTTP.

Pas de routeur, pas de middleware. `Response` n'implémente **pas** `ResponseInterface` : seul son corps est un `StreamInterface`.

## Commandes

```bash
composer install
vendor/bin/phpunit            # toute la suite
vendor/bin/phpunit --filter ResponseTest
```

## Carte de `src/`

| Fichier | Rôle |
|---|---|
| `Request.php` | `createFromServer()` lit les superglobales et `php://input` une fois. Getters URI, méthode, HTTPS, IP, query, body (form, JSON ou query string), fichiers, cookies |
| `Response.php` | Configuration (stream factory, buffer, cookies, CORS), statut, en-têtes normalisés, cookies, `redirect()`, `cache()`/`noCache()`, `cors()`, corps, `emit*()` |
| `HttpStatusTrait.php` | Constantes `HTTP_*` et `$statusReasons`. Utilisé par `Response` et `ResponseException` |
| `MimesTypesTrait.php` | Table `$mimesTypes` (extension vers types MIME) utilisée par `setContentType()` |
| `Session.php` | `start()` (expiration flash/temp), get/set/has/delete, flash, temp, `close()`, `destroy()` |
| `Stream.php` | Décorateur PSR-7 déprécié, conservé pour compatibilité, délègue à nyholm |
| `Exceptions/ResponseException.php` | Base : statut 418 par défaut, `errors`, `extra`, `jsonSerialize()` |
| `Exceptions/*Exception.php` | Une sous-classe par statut : User 400, Access 401, Forbidden 403, Empty 404, NotAcceptable 406, Expired 419, Lock 423, System 500 |

## Tests

- PHPUnit 9.5. `tests/bootstrap.php` est celui de pebble_burn.
- Les classes de test n'ont pas de namespace. Les méthodes s'appellent `testPhraseEnCamelCase`, les assertions passent par `self::assertSame`, et des bannières `// ----` séparent les sections.
- `RequestTest` remplit les superglobales et les restaure dans `tearDown()`. `php://input` est vide en CLI : le parsing JSON est testé en appelant `parseJson()` par réflexion.
- `SessionTest` démarre de vraies sessions (gestionnaire `files`, `session.save_path` par défaut). `phpunit.xml` fixe `session.use_cookies=0` et `session.cache_limiter=""`, sans quoi `session_start()` échoue dès que PHPUnit a affiché sa bannière. Chaque test utilise un identifiant unique, et une « requête » est simulée par `session_write_close()` puis `new Session()` et `start($id)`.
- `ResponseTest` lit `statusReason` (privé) via une closure liée, faute de getter.

## Conventions du code

Respecter le style existant, sans le « moderniser » au passage :
- pas de `declare(strict_types=1)` ;
- constantes sans visibilité ;
- types de retour `static` et docblocks `@return static` ou `@return $this` ;
- certaines méthodes de `Session` n'ont pas de type de retour : ne pas en ajouter en passant.

Une modification de comportement doit être répercutée dans `skills/pebble-http/` (SKILL.md, `references/api-reference.md`, `references/gotchas.md`) et dans le `README.md`.

## Bugs connus

Ils sont listés dans [`TODO.md`](TODO.md). Chacun est **figé par un test** annoté `// BUG:` qui vérifie le comportement *actuel*, dans la section « Known bugs » de `tests/RequestTest.php` ou `tests/ResponseTest.php`.

Pour corriger un bug :
1. Corriger `src/`.
2. Réécrire le test `// BUG:` pour qu'il vérifie le comportement attendu.
3. Mettre à jour l'entrée « (bug) » de `skills/pebble-http/references/gotchas.md` et le SKILL.md.
4. Retirer l'entrée de `TODO.md` (il ne liste que ce qui reste à faire).
