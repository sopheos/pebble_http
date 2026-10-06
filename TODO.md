# TODO — pebble_http

Problèmes restant à traiter, détectés lors de l'audit du 2026-10-06. Le code `src/` n'a **pas** été modifié. Chaque bug est figé par un test qui vérifie le comportement actuel : il faut l'adapter au moment de la correction.

## Bugs

- [ ] **Le corps JSON n'est pas parsé si le `Content-Type` porte un paramètre.** `src/Request.php:498`.
  - La comparaison est `$contentType !== 'application/json'`. Avec `application/json; charset=utf-8`, très courant, `parseJson()` renvoie `null` et le corps brut part dans `mb_parse_str()` : `{"a":1}` donne `['{"a":1}' => '']`, sans erreur.
  - Correctif : comparer le type sans ses paramètres, par exemple `strtolower(trim(explode(';', $contentType)[0])) === 'application/json'`.
  - Test : `tests/RequestTest.php::testJsonBodyWithCharsetIsNotParsedAsJson`.
- [ ] **Le préfixe de cookie n'est jamais appliqué.** `src/Response.php:117, 341`.
  - `setCookiePrefix()` remplit `cookieSettings['prefix']`, mais `addCookie()` construit l'en-tête avec `$name` seul. Un appelant qui compte sur le préfixe pour isoler ses cookies ne l'obtient pas.
  - Correctif : `$header = $settings['prefix'] . $name . '=' . urlencode($value);`. Attention, `Request::cookie()` ne retire pas le préfixe : il faut décider où il est géré en lecture.
  - Test : `tests/ResponseTest.php::testCookiePrefixIsNeverApplied`.
- [ ] **Le code 419 n'a pas de reason phrase.** `src/HttpStatusTrait.php:49, 113`.
  - `HTTP_PAGE_EXPIRED` est déclaré mais absent de `$statusReasons`. `setJsonException(ExpiredException::create())` émet donc `HTTP/1.1 419 Unknown Status`.
  - Correctif : ajouter `self::HTTP_PAGE_EXPIRED => 'Page Expired'` à `$statusReasons`.
  - Test : `tests/ResponseTest.php::testStatus419HasNoReasonPhrase`.

## Sécurité

- [ ] **CORS : n'importe quelle origine est renvoyée avec `Allow-Credentials: true`.** `src/Response.php:57-58, 448-449`.
  - `createFromServer()` copie l'en-tête `Origin` de la requête dans `corsSettings['origin']` sans contrôle, et `cors()` ajoute toujours `Access-Control-Allow-Credentials: true`. Dès que `cors()` est appelé sur une réponse issue de `createFromServer()`, tout site tiers peut lire les réponses authentifiées par cookie de l'utilisateur.
  - Sans `Origin` (ou avec `Response::create()`), l'origine par défaut est `*` : combinée aux credentials, elle est rejetée par les navigateurs, et le CORS ne fonctionne pas du tout.
  - Correctif : une liste blanche d'origines (ne renvoyer `Origin` que s'il y figure, avec `Vary: Origin`), et n'envoyer `Allow-Credentials` que sur demande explicite et jamais avec `*`.
  - Tests : `tests/ResponseTest.php::testCorsReflectsAnyOriginWithCredentials`, `tests/ResponseTest.php::testCorsDefaultCombinesWildcardOriginWithCredentials`.

## Dette / qualité

- [ ] `src/Request.php:284, 306` : `server('HTTPS', '')` et `server('REMOTE_ADDR', '')` passent une valeur par défaut que `server(string $name)` ignore. Sans effet observable aujourd'hui (`null` et `''` donnent le même résultat dans `isSecure()` et `ip()`), mais trompeur. Soit ajouter un paramètre `$default` à `server()`, soit retirer le second argument.
- [ ] `src/Session.php:279` : `destroy()` ne remet pas `$started` à `false`, donc un `start()` ultérieur sur la même instance ne fait rien (non vérifié par un test).
- [ ] `src/Session.php` : `all()`, `setTemp()`, `unmarkFlash()`, `markTemp()`, `unmarkTemp()`, `addCache()`, `delCache()` n'ont pas de type de retour.
- [ ] `src/Session.php:120` : `get()` et `has()` utilisent `isset()`, donc une valeur `null` stockée est vue comme absente, et `start()` purge son marquage flash/temp.
- [ ] `src/Response.php:15` : la propriété `$settings` n'est jamais utilisée.
- [ ] `src/Response.php:80` : `findProtocolVersion()` reprend `SERVER_PROTOCOL` sans validation. Une valeur inattendue (`INCLUDED` en sous-requête, par exemple) part telle quelle dans la ligne de statut (non vérifié).
- [ ] `src/Stream.php` est marqué `@deprecated` : prévoir sa suppression dans une version majeure.
