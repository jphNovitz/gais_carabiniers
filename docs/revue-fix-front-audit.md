# Revue de la branche `fix/front-audit` — recommandations de correction

- **Date de la revue :** 2026-12-14 (revue initiale, puis contrôle des corrections et tests sur une copie de la base de production, le même jour)
- **Base de comparaison :** `main` (`8a97af9`), modifications non commitées de la branche
- **Verdict initial :** changements pertinents et globalement bien réalisés. Un point bloquant (P1) et un point à vérifier sur les données réelles (P2).
- **Verdict après corrections :** ✅ **tous les points P1 à P5 sont traités.** Aucune régression constatée sur une copie MariaDB de la production. Il ne reste que les vérifications de la §5 (tests sur MariaDB, CSS, contrôle manuel mobile) avant le merge.

## Suivi des corrections

| Point | État | Détail |
|---|---|---|
| P1 limite de 20 000 octets | ✅ Corrigé | `max_input_length: -1` + `tests/Twig/EditorialSanitizerTest.php` |
| P2 `style` / `class` / `iframe` | ✅ Rien à faire | Vérifié sur la copie de la base : aucune `iframe`, `style` seulement sur des emojis Facebook déjà en 16 px (voir §6) |
| P3 `masterminds/html5` | ✅ Corrigé | `"masterminds/html5": "^2.7"` dans `require`, lock à jour (`composer validate`) |
| P4 tests `typo_html` | ✅ Corrigé | `tests/Twig/TypoExtensionTest.php` (4 tests) |
| 5.1 CRLF | ✅ Corrigé | Plus de CRLF. `.gitattributes` non ajouté (optionnel) |
| 5.2 `aria-hidden` | ✅ Corrigé | 5 icônes du footer |
| 5.3 filtre `tel_href` | ✅ Corrigé | Footer + `club/contact.html.twig` |
| 5.4 classes `swap` | ✅ Corrigé | Retirées du template et du test |
| 5.5 Échap sous-menu | ✅ Corrigé autrement | Cible Stimulus `submenu` sur le menu principal (voir 5.5) |
| Tests sur MariaDB | ✅ Fait | 15 tests OK (47 assertions) sur `app_test` (MariaDB 10.11.20) |
| Connexion de l'admin en base | ✅ Fait | `tests/Controller/DatabaseAdminLoginTest.php` (2 tests OK, le test CSRF échoue bien si `enable_csrf` est retiré). Reste le contrôle après déploiement (§8.4) |

---

## 0. Ce qui a été vérifié

| Vérification | Résultat |
|---|---|
| `php bin/console lint:twig templates` | OK (60 fichiers) |
| `php bin/console lint:yaml config` | OK (35 fichiers) |
| `php bin/console lint:container` | OK |
| `php bin/phpunit --filter Navigation` | OK (2 tests, 5 assertions) |
| `php bin/phpunit` (suite complète) | 12 erreurs `could not find driver` : l'extension `pdo_pgsql` manque en local (environnement, pas la branche) |
| Essai manuel de `sanitize_html('editorial')\|typo_html` | Voir P1, P2 et §4 |
| **Après corrections :** `php bin/phpunit tests/Twig` | OK (6 tests, 12 assertions) |
| **Après corrections :** `php bin/phpunit` (suite complète) | 20 tests, 12 erreurs, toutes `could not find driver` : les tests sont configurés pour PostgreSQL (voir §5) |
| **Après corrections :** tests sur une copie de la base de production | Voir §6 |

---

## P1 — BLOQUANT : les contenus longs sont tronqués en silence

> ✅ **Corrigé.** `max_input_length: -1` dans `config/packages/html_sanitizer.yaml`, couvert par `tests/Twig/EditorialSanitizerTest.php::testLongContentIsNotTruncated`. Sur la copie de la base, le plus gros contenu fait 9 599 octets (catégorie) : la limite n'était pas encore atteinte, mais l'aurait été tôt ou tard.

### Constat
Par défaut, le `HtmlSanitizer` de Symfony coupe toute entrée au-delà de **20 000 octets**
(`vendor/symfony/html-sanitizer/HtmlSanitizerConfig.php:102` → `private int $maxInputLength = 20_000;`).

Cela touche tous les endroits où le filtre est désormais appliqué :

- `templates/post/show.html.twig:57`
- `templates/category/show.html.twig:62`
- `templates/faq/index.html.twig:40`
- `templates/facebook/show.html.twig:70`
- `templates/landing/_facebook-event.html.twig:21`

Un article long, ou contenant une image collée en base64 dans CKEditor (`<img src="data:image/...">`, souvent plusieurs centaines de Ko), sera **coupé sans erreur ni log**.

### Correction
`config/packages/html_sanitizer.yaml` :

```yaml
framework:
    html_sanitizer:
        sanitizers:
            editorial:
                allow_safe_elements: true
                allow_relative_links: true
                allow_relative_medias: true
                # Défaut Symfony = 20000 octets : contenu tronqué silencieusement au-delà.
                # -1 = pas de limite (contenu saisi uniquement par des admins).
                max_input_length: -1
```

> Si une limite est préférée à `-1`, mesurer d'abord le plus gros contenu en base :
> ```sql
> SELECT MAX(octet_length(content)) FROM post;
> SELECT MAX(octet_length(content)) FROM category;
> SELECT MAX(octet_length(answer)) FROM faq;
> SELECT MAX(octet_length(description)) FROM facebook_event;
> ```
> puis fixer une valeur nettement au-dessus (ex. `1000000`).

### Test de non-régression conseillé
`tests/Twig/EditorialSanitizerTest.php` :

```php
<?php

namespace App\Tests\Twig;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

final class EditorialSanitizerTest extends KernelTestCase
{
    public function testLongContentIsNotTruncated(): void
    {
        self::bootKernel();
        /** @var Environment $twig */
        $twig = self::getContainer()->get(Environment::class);

        $html = str_repeat('<p>Lorem ipsum dolor sit amet.</p>', 2000) . '<p>FIN-DU-CONTENU</p>';
        self::assertGreaterThan(20_000, \strlen($html));

        $out = $twig->createTemplate("{{ h|sanitize_html('editorial') }}")->render(['h' => $html]);

        self::assertStringContainsString('FIN-DU-CONTENU', $out);
    }
}
```

---

## P2 — À VÉRIFIER : perte de mise en forme CKEditor (`style`, `class`, `iframe`)

> ✅ **Vérifié, rien à faire.** Sur la copie MariaDB de la production :
>
> | Table | Contenus | `iframe` | `style=` | `class=` | base64 | scripts | Taille max |
> |---|---|---|---|---|---|---|---|
> | `posts` | 1 | 0 | 0 | 0 | 0 | 0 | 890 o |
> | `category` | 5 | 0 | 0 | 0 | 0 | 0 | 9 599 o |
> | `faq` | 11 | 0 | 0 | 0 | 0 | 0 | 445 o |
> | `facebook_event` | 26 | 0 | 5 | 10 | 0 | 0 | 4 088 o |
>
> Les 5 `style=` sont tous `style="height:16px; width:16px"` sur des emojis Facebook (`static.xx.fbcdn.net/images/emoji.php/v9/.../16/...png`), qui font déjà 16 px : aucun changement visible. Les `class=` sont des classes générées par Facebook (`x15mokao …`), sans effet sur le site.
> Le passage du sanitizer sur les 43 contenus ne fait perdre **aucun texte, aucune image et aucun lien**.
> La décision (retirer `style`, `class` et `iframe`) est figée par `EditorialSanitizerTest::testEditorialFormattingIsPreservedWithoutInlineStylesOrEmbeds`.
>
> ⚠️ Les requêtes ci-dessous étaient écrites pour PostgreSQL et avec un nom de table erroné. Version MariaDB utilisée (la table des articles s'appelle **`posts`**) :
> ```sql
> SELECT 'posts' src, COUNT(*) n, SUM(content REGEXP '<iframe') iframes, SUM(content REGEXP 'style=') styles,
>        SUM(content REGEXP 'class=') classes, SUM(content REGEXP 'src="data:') b64,
>        SUM(content REGEXP '<script|onclick|onerror') scripts, MAX(LENGTH(content)) max_octets FROM posts
> UNION ALL SELECT 'category', COUNT(*), SUM(content REGEXP '<iframe'), SUM(content REGEXP 'style='), SUM(content REGEXP 'class='),
>        SUM(content REGEXP 'src="data:'), SUM(content REGEXP '<script|onclick|onerror'), MAX(LENGTH(content)) FROM category
> UNION ALL SELECT 'faq', COUNT(*), SUM(answer REGEXP '<iframe'), SUM(answer REGEXP 'style='), SUM(answer REGEXP 'class='),
>        SUM(answer REGEXP 'src="data:'), SUM(answer REGEXP '<script|onclick|onerror'), MAX(LENGTH(answer)) FROM faq
> UNION ALL SELECT 'facebook_event', COUNT(*), SUM(description REGEXP '<iframe'), SUM(description REGEXP 'style='), SUM(description REGEXP 'class='),
>        SUM(description REGEXP 'src="data:'), SUM(description REGEXP '<script|onclick|onerror'), MAX(LENGTH(description)) FROM facebook_event;
> ```
> Avec `php bin/console dbal:run-sql`, ajouter `--force-fetch` pour afficher le résultat d'un `SELECT`.
> À relancer si de nouveaux contenus avec vidéos sont ajoutés un jour (voir l'option b ci-dessous).

### Constat
Essai réalisé avec le sanitizer `editorial` :

| Entrée | Sortie |
|---|---|
| `<h2 class="x" style="color:red">` | `<h2>` (attributs `class` et `style` supprimés) |
| `<iframe src="https://www.youtube.com/embed/...">` | supprimé entièrement |
| `<figure class="image">` | `<figure>` |
| `<script>`, `onclick="..."` | supprimés (comportement voulu) |
| `<img src="/images/...">`, `<img src="https://...">`, `<table>`, `<a target="_blank">` | conservés |

CKEditor 4 (barre `standard` + mode Source, cf. `config/packages/fos_ckeditor.yaml`) génère couramment :
- `style="width:…px;height:…px;float:left"` sur les images ;
- `border`, `cellpadding`, `style` sur les tableaux ;
- des `iframe` (vidéos YouTube) collées en mode Source.

Ces mises en forme seront perdues sur les articles, catégories, FAQ et événements. La mise en page `prose` (`templates/_layout/page_detail.html.twig:112`) limite les dégâts visuels (images en `max-width:100%`), mais les flottants, alignements et vidéos disparaîtront.

### Action 1 — mesurer l'impact sur les données réelles
```sql
SELECT id, title FROM post     WHERE content ~* '<iframe|style="|class="';
SELECT id, title FROM category WHERE content ~* '<iframe|style="|class="';
SELECT id FROM faq             WHERE answer  ~* '<iframe|style="|class="';
SELECT id FROM facebook_event  WHERE description ~* '<iframe|style="|class="';
```
(adapter les noms de tables et colonnes au schéma réel)

### Action 2 — selon le résultat

**a) Aucun résultat, ou résultats sans importance :** ne rien changer.

**b) Vidéos YouTube présentes :** autoriser `iframe` seulement pour les hôtes vidéo :

```yaml
            editorial:
                allow_safe_elements: true
                allow_relative_links: true
                allow_relative_medias: true
                max_input_length: -1
                allow_elements:
                    iframe: ['src', 'width', 'height', 'allowfullscreen', 'title']
                allowed_media_hosts:
                    - www.youtube.com
                    - www.youtube-nocookie.com
                    - player.vimeo.com
```

> ⚠️ `allowed_media_hosts` s'applique à **tous** les médias (dont `img`). Si des images externes sont utilisées, ajouter leurs hôtes ou ne pas définir cette clé.
> Quand `allowed_media_hosts` est défini, vérifier aussi que les images relatives (`/images/blog/...`) restent affichées (`allow_relative_medias: true` le permet).

**c) Images positionnées en `style` (float/width) importantes :** préférer une règle CSS dans le thème `prose` plutôt que de réautoriser `style` (risque d'injection CSS, et le sanitizer Symfony ne filtre pas les propriétés CSS une par une). Par exemple dans `assets/styles/app.css` :
```css
.prose img { height: auto; }
```
Si `style` doit quand même être conservé :
```yaml
                allow_attributes:
                    style: ['img', 'table', 'td', 'th', 'p']
```

**d) Ajouter à `EditorialSanitizerTest` un test qui fige la décision prise** (iframe YouTube conservée ou supprimée, etc.).

---

## P3 — Dépendance `masterminds/html5` non déclarée

> ✅ **Corrigé.** `"masterminds/html5": "^2.7"` dans `composer.json` (`require`), `composer validate` OK.

### Constat
`src/Twig/Extension/TypoExtension.php` utilise directement `Masterminds\HTML5`. Le paquet n'est présent qu'en dépendance transitive de `symfony/html-sanitizer`. Si celui-ci change de parseur (ex. passage au parseur HTML natif de PHP 8.4), `typo_html` cassera.

### Correction
```bash
composer require masterminds/html5:^2.7
```
Vérifier ensuite que `composer.json` contient bien `"masterminds/html5": "^2.7"` dans `require`.

---

## P4 — Tests manquants pour `typo_html`

> ✅ **Corrigé.** `tests/Twig/TypoExtensionTest.php` (attributs intacts, `pre`/`code` intacts, guillemets français, chaîne vide) : 4 tests OK.

`typo_html` corrige un vrai bug (voir §4), mais aucun test ne le protège. Ajouter `tests/Twig/TypoExtensionTest.php` :

```php
<?php

namespace App\Tests\Twig;

use App\Twig\Extension\TypoExtension;
use PHPUnit\Framework\TestCase;

final class TypoExtensionTest extends TestCase
{
    private TypoExtension $ext;

    protected function setUp(): void
    {
        $this->ext = new TypoExtension();
    }

    public function testAttributesAreNotModified(): void
    {
        $out = $this->ext->typoHtml('<a href="https://example.com/?a=1">Lien : ici</a>');

        self::assertStringContainsString('href="https://example.com/?a=1"', $out);
        self::assertStringContainsString("Lien&nbsp;: ici", $out);
    }

    public function testCodeAndPreAreNotModified(): void
    {
        $out = $this->ext->typoHtml('<pre><code>a: b ?</code></pre><p>Question ?</p>');

        self::assertStringContainsString('<pre><code>a: b ?</code></pre>', $out);
        self::assertStringContainsString('Question&nbsp;?', $out);
    }

    public function testFrenchQuotes(): void
    {
        $out = $this->ext->typoHtml('<p>« citation »</p>');

        self::assertSame("<p>«&nbsp;citation&nbsp;»</p>", $out);
    }

    public function testEmptyString(): void
    {
        self::assertSame('', $this->ext->typoHtml(''));
    }
}
```

> Les résultats attendus de ces 4 tests ont été vérifiés par un appel direct à `typoHtml()` sur la branche actuelle : les tests doivent passer tels quels.

---

## P5 — Corrections mineures (nits)

> ✅ **5.1 à 5.5 corrigés** (5.1 sans `.gitattributes`, qui reste optionnel ; 5.5 avec une autre solution, décrite plus bas).

### 5.1 Fichier `TypoExtension.php` en CRLF
Git signale : `CRLF will be replaced by LF`. Normaliser avant le commit :
```bash
sed -i 's/\r$//' src/Twig/Extension/TypoExtension.php
```
Option : ajouter un `.gitattributes` avec `* text=auto eol=lf`.

### 5.2 `aria-hidden` appliqué à une seule icône du footer
`templates/_footer/_footer.html.twig` : seule l'icône téléphone (l.28) reçoit `'aria-hidden': 'true'`. Faire de même pour les icônes décoratives :
- l.18 `flowbite:map-pin-alt-solid`
- l.23 `flowbite:envelope-solid`
- l.33 `flowbite:credit-card-solid`
- l.90 `flowbite:linkedin-solid` (le lien a déjà un `aria-label`)

```twig
{{ ux_icon('flowbite:envelope-solid', {'class': 'w-4 h-4 absolute left-0 top-1', 'aria-hidden': 'true'}) }}
```

### 5.3 Nettoyage du numéro de téléphone incohérent entre footer et page contact
- Footer (`_footer.html.twig:29`) : retire espaces, espaces insécables (U+00A0, U+202F), `( ) . - /`.
- Contact (`templates/club/contact.html.twig:97`) : retire seulement `' '`.

Centraliser dans un filtre Twig, par exemple dans `TypoExtension` (ou une extension dédiée) :
```php
new TwigFilter('tel_href', static fn (?string $n): string => preg_replace('/[^\d+]/', '', (string) $n)),
```
puis dans les deux templates :
```twig
<a href="tel:{{ globalInfos.phoneNumber|tel_href }}">{{ globalInfos.phoneNumber }}</a>
<a href="tel:{{ club.phoneNumber|tel_href }}" class="link link-primary">{{ club.phoneNumber }}</a>
```

### 5.4 Classes `swap swap-rotate` conservées sur le `<summary>` du menu mobile
`templates/_header/_header.html.twig:21` : les icônes n'utilisent plus `.swap-on`/`.swap-off` (remplacées par `group-open/mobile:*`), donc `swap swap-rotate` ne sert plus à rien visuellement. Les classes restent uniquement parce que `tests/Controller/NavigationControllerTest.php:34` les attend (`summary.swap.swap-rotate`).
Recommandation : les retirer du template **et** du sélecteur de test (`details#mobile-main-menu > summary`), afin que le test vérifie la structure plutôt qu'une classe CSS.

### 5.5 Échap dans le sous-menu « Compétitions » mobile
`_header.html.twig:70` : le sous-menu écoute `keydown.esc@document`, et le menu parent (l.20) écoute `keydown.esc`. Un seul Échap ferme les deux menus à la fois. Ce n'est pas bloquant. Pour fermer niveau par niveau, remplacer sur la l.70 `keydown.esc@document->navigation-dropdown#close` par `keydown.esc->navigation-dropdown#closeFromKeyboard:stop`.

> ✅ **Corrigé autrement (plus propre) :** le sous-menu mobile n'a plus son propre contrôleur. Il est déclaré comme cible `submenu` du contrôleur `navigation-dropdown` du menu principal (`data-navigation-dropdown-target="submenu"`).
> - Échap dans le sous-menu ferme seulement le sous-menu et remet le focus sur son `summary`. Un second Échap ferme le menu principal.
> - Un clic en dehors du sous-menu ne ferme que le sous-menu. Le menu principal plein écran reste ouvert.
> - Le menu « Compétitions » sur ordinateur (`#competitions-menu`, sans cible `submenu`) garde son comportement.
>
> Validé en lisant le code, pas encore dans un navigateur (voir §5).

---

## 4. Changements validés (rien à faire)

| Changement | Pourquoi c'est correct |
|---|---|
| `post.content\|typo\|raw` → `sanitize_html\|typo_html` | **Corrige un bug réel** : l'ancien `typo` s'appliquait à tout le HTML, attributs compris (`href="https://…"` devenait `https&nbsp;://…`, lien cassé). Le nouveau filtre ne touche que les nœuds texte, sans toucher à `pre` et `code`. Vérifié. |
| `\|raw` → `sanitize_html('editorial')` (catégories, FAQ, événements) | Défense en profondeur contre les XSS : `<script>` et `on*=` sont supprimés. Vérifié. |
| CSRF au login (`security.yaml` `enable_csrf: true` + champ `_csrf_token`) | Le login n'avait **aucune** protection CSRF. Sortir `authenticate` des `stateless_token_ids` est cohérent : pas de `csrf_protection_controller.js` dans le projet, le jeton en session est donc plus fiable. |
| `Post::getFirstParagraph()` + suppression de `\|raw` dans `_bento.html.twig` | Entités décodées puis échappées par Twig : même rendu, sans `raw`. |
| Menu mobile `<details>/<summary>` + suppression de `mobile_dropdown_controller.js` | Fonctionne sans JS, se ferme avec Échap et avant la mise en cache Turbo. Plus aucune référence au contrôleur supprimé. Remet le template en accord avec `NavigationControllerTest` (qui échouait sur `main`). |
| `event_timer_controller.js` | Avant : affichait le temps écoulé (`Math.abs`) après le début. Maintenant : « L'événement a commencé. » et arrêt de l'intervalle. Valeur `toto` inutilisée retirée. |
| FAQ en `<details name="faq">` | Supporté par daisyUI 5.5 (`collapse` sur `details`). Ouvre la 1ʳᵉ question (avant, c'était la dernière, tous les radios étant `checked`). Accordéon exclusif dans les navigateurs récents. |
| `phone:` → `tel:`, `lang="fr-BE"`, `p-4rounded-2xl`, `w-full²`, `aria-label` réseaux sociaux | Corrections correctes. |

---

## 5. Checklist avant merge

- [x] P1 : `max_input_length` configuré + `EditorialSanitizerTest`
- [x] P2 : requêtes SQL exécutées sur une copie de la production, décision prise (retirer `iframe`/`style`), test figé
- [x] P3 : `masterminds/html5` déclaré
- [x] P4 : `TypoExtensionTest`
- [x] P5 : nits
- [x] Vérification des contenus réels : 47 pages affichées et comparées à `main`, sans régression (voir §6)
- [x] **Suite complète `php bin/phpunit` sur MariaDB** : `compose.test.yaml` (MariaDB 10.11.20, port 13307, base `app_test` dédiée) + `DATABASE_URL` dans `.env.test`. Résultat : **OK (13 tests, 37 assertions)**. Les 3 tests générés obsolètes (`ClubControllerTest`, `FacebookEventControllerTest`, `MeetingcontrollerControllerTest`, qui visaient des routes disparues) sont remplacés par `AdminPagesTest` et `PublicPagesTest`, et `RoundControllerTest` est corrigé.
- [x] **Test de connexion d'un admin enregistré en base** (§8.3) : `DatabaseAdminLoginTest`, suite complète OK (15 tests, 47 assertions).
- [ ] **Après le déploiement : se connecter avec le vrai compte admin de production** (§8.4).
- [ ] Recompiler le CSS au déploiement (`php bin/console tailwind:build --minify`) : nouvelles classes `group-open/mobile:*`, `[&::-webkit-details-marker]:hidden`
- [ ] Vérification manuelle sur mobile : ouverture et fermeture du menu, sous-menu Compétitions, Échap (un niveau à la fois), navigation Turbo, bouton retour
- [ ] Commiter les fichiers non suivis : `config/packages/html_sanitizer.yaml`, `tests/Twig/`, `compose.test.yaml`, `tests/Controller/AdminPagesTest.php`, `tests/Controller/PublicPagesTest.php`, `tests/Controller/DatabaseAdminLoginTest.php`, ce document
- [ ] Optionnel : `.gitattributes` avec `* text=auto eol=lf` (5.1)
- [ ] Plus tard (hors périmètre) : dépréciations `User::eraseCredentials()` (Symfony 7.3) et `LazyGhostTrait` (bibliothèque)

---

## 6. Tests sur une copie de la base de production (MariaDB 10.11.20)

Tous les tests ont été faits en **lecture seule**, en environnement `dev`, sur la copie configurée dans `.env.local`.

### 6.1 Comparaison `main` / branche, page par page
47 pages affichées avec les mêmes données sur `main` et sur la branche : accueil, FAQ, contact, agenda, résultats, classements, politique de confidentialité, login, 5 catégories, 1 article, 26 événements et 5 rencontres. Comparaison du texte visible, de tous les liens (`a[href]`) et de toutes les images (`img[src]`).

| Différence | Pages | Explication |
|---|---|---|
| `href="phone:+32…"` → `href="tel:+32…"` | 41 | Correction attendue : le lien téléphone du footer fonctionne. |
| Texte de `/edito/meilleurs-voeux-2026` | 1 | **Bug corrigé par la branche.** Sur `main`, la page affiche « l&rsquo ;aube », « anné ;e », « v&oelig ;ux » : l'ancien filtre `typo` insérait une espace dans les entités HTML. La branche affiche « l'aube », « année », « vœux ». |
| « 2025 » dans le choix d'année de `/classement/*` | 2 | **Pas lié à la branche :** `data/standings_2025.php` est ignoré par git et n'existait que dans le projet local, pas dans la copie de `main` (voir 7.3). |

Toutes les autres différences : aucune. Les codes HTTP sont identiques (200, ou 302 pour `/classement` et les rencontres).

### 6.2 Sanitizer sur les contenus réels
43 contenus (articles, catégories, FAQ, événements) passés dans le sanitizer `editorial` : **0 texte modifié, 0 image retirée, 0 lien retiré.**

---

## 7. Problèmes existants hors périmètre de la branche

Trouvés pendant les tests de la §6. Ils existent déjà sur `main` et **ne bloquent pas le merge**. À traiter dans une autre branche.

### 7.1 Meta descriptions et JSON-LD doublement échappés (SEO)
- `templates/facebook/show.html.twig` l.3 (`seo_description`, `og_description`, `twitter_description`) et l.21 (JSON-LD `description`) : `facebookEvent.description|striptags` garde les entités HTML stockées en base (`&agrave;`, `&#39;`), que Twig échappe ensuite une seconde fois. Résultat dans le `<head>` : `inviter &amp;agrave; leur tir de P&amp;acirc;ques`. Concerne 25 des 26 pages d'événements.
- `/resultats-tir-aux-plaquettes` : la meta description contient `l&amp;#039;année` (texte de `page_summary` dans `templates/meeting/index.html.twig` l.24, échappé deux fois par le layout).
- **Correction proposée :** un filtre `plain_text` (dans `TypoExtension`, par exemple) qui fait `html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')` puis normalise les espaces, à utiliser à la place de `|striptags` pour les métadonnées et le JSON-LD. Pour le `page_summary` réutilisé en meta, vérifier où le layout `_layout/page_detail.html.twig` l'échappe.

### 7.2 Schéma Doctrine pas synchronisé avec la base
`php bin/console doctrine:schema:validate` :
- associations incohérentes : `Member#clubMemberships` ↔ `ClubMembership#shooter`, et `MeetingParticipant#roundShots` ↔ `RoundShot#meetingParticipant` ;
- `YearSnapshot#averageHits` est typé `float`, alors que le type `decimal` renvoie une `string` ;
- 3 `ALTER TABLE` en attente (`shooting_category` sur `meeting_snapshot`, `year_snapshot` et `meeting_participant`, plus `average_hits`).

À corriger avec une migration dédiée.

### 7.3 `data/standings_2025.php` ignoré par git
Le classement 2025 vient de ce fichier (`Static2025AnnualStandingProvider`). Il n'est pas versionné : **vérifier qu'il est présent sur le serveur de production**, sinon l'année 2025 disparaît du sélecteur de `/classement/*`.

### 7.4 Emojis Facebook chargés depuis `static.xx.fbcdn.net`
Les descriptions d'événements copiées depuis Facebook chargent les emojis directement depuis le CDN de Facebook. Ces adresses peuvent changer ou être bloquées. À terme, remplacer ces `<img>` par les caractères emoji eux-mêmes (l'attribut `alt` contient déjà le caractère).

### 7.5 Sécurité
Pendant les tests, `php bin/console debug:dotenv` a affiché **en partie le mot de passe** de la base configurée dans `.env.local`. Si cette copie partage ses identifiants avec la production, changer le mot de passe.

---

## 8. Connexion admin : éviter toute régression

### 8.1 Pourquoi c'est un point sensible
La branche modifie la page de connexion :
- `config/packages/security.yaml` : `enable_csrf: true` sur `form_login` ;
- `config/packages/csrf.yaml` : `authenticate` retiré des jetons sans état, donc le jeton est stocké en session ;
- `templates/login/index.html.twig` : champ caché `_csrf_token` (`csrf_token('authenticate')`).

**Si l'une de ces trois modifications manque ou est mal déployée, plus personne ne peut se connecter à l'admin.**

En production, **l'admin est un utilisateur enregistré en base** (table `user`, fournisseur `app_user_provider`). Le pare-feu utilise `chain_provider` = `in_memory` (variables `ADMIN_EMAIL` / `ADMIN_PASSWORD_HASH`), puis `app_user_provider` (base).

> ⚠️ La copie de production utilisée pour la §6 a une table `user` **vide** : l'admin de production n'a donc pas pu être testé sur cette copie. Il faut une vérification spécifique (8.3 et 8.4).

### 8.2 Ce qui est couvert aujourd'hui
| Cas | Couvert ? |
|---|---|
| Admin `in_memory` (`ADMIN_EMAIL` de `.env.test`) se connecte et ouvre `/admin/club`, `/admin/facebook-event` | ✅ `AdminPagesTest` |
| `/admin/...` sans connexion redirige vers `/login` | ✅ `AdminPagesTest`, `RoundControllerTest` |
| **Admin enregistré en base** se connecte | ✅ `DatabaseAdminLoginTest::testDatabaseAdminCanLogInAndOpenAdmin` |
| Connexion **sans** jeton CSRF refusée | ✅ `DatabaseAdminLoginTest::testLoginWithoutCsrfTokenIsRejected` (échoue bien si `enable_csrf` est retiré) |

### 8.3 Test ajouté : `tests/Controller/DatabaseAdminLoginTest.php`
Ajouté au dépôt dans une version légèrement améliorée (email aléatoire, nettoyage par identifiant, vérification de `table.datagrid`). Version d'origine proposée :

```php
<?php

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class DatabaseAdminLoginTest extends WebTestCase
{
    private const EMAIL = 'db-admin@example.test';
    private const PASSWORD = 'db-admin-test';

    public function testDatabaseAdminCanLogInAndOpenAdmin(): void
    {
        $client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $user = (new User())->setEmail(self::EMAIL)->setRoles(['ROLE_ADMIN'])->setIsVerified(true);
        $user->setPassword($hasher->hashPassword($user, self::PASSWORD));
        $em->persist($user);
        $em->flush();

        try {
            $client->request('GET', '/admin/club');
            self::assertResponseRedirects('/login');

            $form = $client->followRedirect()->filter('form[action="/login"]')->form([
                '_username' => self::EMAIL,
                '_password' => self::PASSWORD,
            ]);
            $client->submit($form);

            self::assertResponseRedirects('/admin/club');
            $client->followRedirect();
            self::assertResponseIsSuccessful();
        } finally {
            $em->remove($em->getRepository(User::class)->findOneBy(['email' => self::EMAIL]));
            $em->flush();
        }
    }

    public function testLoginWithoutCsrfTokenIsRejected(): void
    {
        $client = self::createClient();
        $client->request('POST', '/login', ['_username' => 'admin@example.test', '_password' => 'front-audit-test']);

        self::assertResponseRedirects('/login');
        $client->request('GET', '/admin/club');
        self::assertResponseRedirects('/login');
    }
}
```

### 8.4 Vérification après déploiement (production)
1. Vider le cache : `php bin/console cache:clear --env=prod`.
2. Ouvrir `/login` en navigation privée et vérifier dans le code source que `<input type="hidden" name="_csrf_token" value="…">` contient bien une **longue valeur aléatoire**, et non `csrf-token` ou une valeur vide.
3. Se connecter avec le **compte admin de production** et ouvrir `/admin`.
4. En cas d'échec avec « Jeton CSRF invalide » : vérifier que les sessions fonctionnent en production (dossier de sessions accessible en écriture, cookie de session bien envoyé en HTTPS). Le jeton de connexion est désormais stocké en session.
5. **Retour arrière rapide** si besoin : retirer `enable_csrf: true` de `security.yaml` et vider le cache. Le champ caché du template est alors ignoré, sans erreur.

### 8.5 À ne pas faire dans le cadre de cette branche
- **Ne pas retirer `ADMIN_EMAIL` / `ADMIN_PASSWORD_HASH`** de l'environnement de production : `config/services.yaml` (l.8-9) les lit. Si elles manquent, le conteneur ne démarre pas, même si l'admin réel est en base.
- **Ne pas supprimer `RegistrationController`** (`/admin/register`, réservé à `ROLE_ADMIN`) sans savoir s'il sert à créer les comptes admin en base. À savoir : il redirige vers la route `app_default`, qui **n'existe pas** (l.58 et l.93). Une inscription ou une validation d'email aboutirait à une erreur 500. Ce bug existait déjà avant la branche, et il est à corriger à part (remplacer par `admin` ou `app_home`).

---

## 9. Suivi SEO : branche `fix/front-audit-followup`

Revue du 2026-12-14, sur les modifications non commitées par-dessus `a89bf52`.

### 9.1 Ce qui a été vérifié
- `php bin/phpunit` : **OK (21 tests, 88 assertions)** sur MariaDB (`app_test`). La base de test reste vide après les tests (`SeoMetadataTest` supprime ses données).
- `lint:twig`, `lint:yaml`, `lint:container` OK, `git diff --check` OK.
- Rendu du `<head>` vérifié sur `/`, `/faq`, `/login`, `/contact`, `/resultats-tir-aux-plaquettes`, `/competitions-tir-sportif/agenda?page=2` :
  - le `canonical` et `og:url` ignorent les paramètres (`?utm_…`, `?page=…`) ;
  - les balises `og:*` et `twitter:*` reprennent le titre et la description de la page ;
  - `/login` est en `noindex`, `/classement` renvoie une 301 vers `/classement/standard`, rien n'apparaît avant le `<!DOCTYPE>`.
- **Le point 7.1 est corrigé** : filtre `plain_text`, plus d'échappement en double dans les meta descriptions ni dans le JSON-LD des événements, et JSON-LD des catégories généré par `json_encode`.
- **Sitemap** : l'ancien `public/sitemap.xml` statique (49 URLs) est remplacé par le sitemap dynamique (PrestaSitemapBundle + `SitemapSubscriber`). Vérifié en lisant le code (la base locale était inaccessible) : toutes les pages restent couvertes, avec des URLs plus justes (`/resultats-tir-aux-plaquettes/{slug}/standard|appuye` au lieu des URLs qui redirigent, `/classement/standard|appuye` au lieu de `/classement`). Seule URL perdue : `calendrier-gc-bernissart_2026.pdf` (voir 9.5).
  - **Vérifié ensuite avec la base locale** (MySQL 8, données plus anciennes que la production) : les 6 sections (`default`, `post`, `category`, `meeting`, `facebook_event`) répondent en 200, 33 URLs. Chaque URL de l'ancien sitemap absente du nouveau s'explique par les données locales (catégorie `disciplines-tir-sportif-bernissart` et 8 événements 2026 absents de la base locale, rencontres non clôturées) ou par un remplacement voulu (`/classement`, URLs de rencontre sans catégorie, PDF). Aucune URL perdue à cause du code.
  - ⚠️ Seules les rencontres au statut **`closed`** apparaissent dans le sitemap. Après le déploiement, vérifier que `/sitemap.meeting.xml` contient bien les rencontres attendues (l'ancien sitemap en listait 12).

**Verdict : prêt à commiter.** Les points ci-dessous sont des vérifications de déploiement et des améliorations.

### 9.2 À faire au déploiement
- [ ] **Supprimer `public/sitemap.xml` sur le serveur.** Si le déploiement ne supprime pas les fichiers retirés du dépôt (FTP, `rsync` sans `--delete`), l'ancien fichier statique masque le sitemap dynamique.
- [ ] **Vérifier que le `canonical` et `og:url` commencent par `https://`.** Ils sont construits à partir de la requête (`url(route, params)`), et `framework.trusted_proxies` n'est pas configuré. Derrière un proxy ou un CDN, ils sortiraient en `http://`. Dans ce cas, configurer `SYMFONY_TRUSTED_PROXIES`.
- [ ] Ouvrir `https://gc-bernissart.be/sitemap.xml` et `https://gc-bernissart.be/robots.txt`, puis soumettre de nouveau le sitemap dans Google Search Console.
- [ ] Vérifier que `/sitemap.meeting.xml` liste toutes les rencontres clôturées (statut `closed`).
- [ ] **Vérifier que `UX_MAP_DSN` est défini en production** (voir 9.4).
- [ ] Commiter les fichiers non suivis : `public/robots.txt`, `tests/Controller/SeoMetadataTest.php`.

### 9.3 Événements : ajouter `location` au JSON-LD
**Constat.** Le JSON-LD `Event` de `templates/facebook/show.html.twig` n'a pas de `location`. Google exige `name`, `startDate` **et `location`** pour afficher un événement en résultat enrichi. Sans ce champ, Search Console signale « Champ obligatoire manquant : location », et l'événement n'est pas éligible. Ce manque existait déjà avant la branche.

**Ce qu'il faut :** un `Place` avec un nom et une adresse postale (`PostalAddress`). Les coordonnées `geo` sont recommandées, pas obligatoires.

**Tout existe déjà dans le projet :**
- l'adresse est dans l'entité `Club` (`street`, `streetNumber`, `postCode`, `city`), disponible dans les templates via `globalInfos` ;
- les coordonnées sont dans `ClubController::CLUB_LATITUDE` / `CLUB_LONGITUDE` ;
- `templates/club/contact.html.twig` (l.3-24) construit déjà ce bloc, avec des valeurs de secours (`Rue Lotard 16`, `7320`, `Bernissart`, `BE`).

**⚠️ Question à trancher avant :** tous les événements de l'agenda ont-ils lieu au club ? Si certains se déroulent ailleurs, mettre l'adresse du club partout donnerait une **fausse information** à Google, ce qui est pire que de ne rien mettre. Il faudrait alors un champ « lieu » optionnel sur `FacebookEvent`, avec l'adresse du club par défaut.

**Correction proposée** (si tous les événements ont lieu au club), dans le JSON-LD de `templates/facebook/show.html.twig` :
```twig
{% set club = globalInfos ?? null %}
...
'location': {
    '@type': 'Place',
    'name': club and club.name ? club.name : 'Les Gais Carabiniers de Bernissart',
    'address': {
        '@type': 'PostalAddress',
        'streetAddress': club and club.street ? [club.street, club.streetNumber]|filter(v => v)|join(' ') : 'Rue Lotard 16',
        'postalCode': club and club.postCode ? club.postCode : '7320',
        'addressLocality': club and club.city ? club.city : 'Bernissart',
        'addressCountry': 'BE'
    }
},
```
Mieux : extraire ce bloc d'adresse dans un partial ou une fonction Twig commune à `contact` et aux événements, pour ne pas dupliquer les valeurs de secours.

**Test à ajouter** dans `SeoMetadataTest::testEventMetadataUsesVerifiedDetailsAndDecodedText` :
```php
self::assertSame('Place', $eventData['location']['@type']);
self::assertSame('BE', $eventData['location']['address']['addressCountry']);
self::assertNotEmpty($eventData['location']['address']['streetAddress']);
```

### 9.4 Page contact : tout est en place
Rendu vérifié (avec `UX_MAP_DSN=leaflet://default`) : HTTP 200, `canonical` correct, carte Leaflet présente, JSON-LD `SportsActivityLocation` complet (nom, URL, adresse postale, `geo`, `hasMap`).

Un seul point : **`UX_MAP_DSN` n'est défini que dans `.env.local`.**
- En test, `/contact` renvoie une erreur 500 (`Renderer::fromString(): Argument #1 ($dsn) must be of type string, null given`). C'est pour ça qu'aucun test ne couvre cette page.
- En production, la page dépend de la présence de cette variable.

**Correction :** ajouter dans `.env` (la valeur n'est pas secrète) :
```dotenv
UX_MAP_DSN=leaflet://default
```
puis ajouter `/contact` aux pages testées (`PublicPagesTest` ou `SeoMetadataTest`).

Optionnel : ajouter `telephone` et `email` au JSON-LD de contact (données déjà disponibles dans `globalInfos`), utile pour le référencement local.

### 9.5 Améliorations reportées
- **Meta description de `/resultats-tir-aux-plaquettes` coupée en pleine phrase.** Elle reprend `page_summary` tronqué à 160 caractères : « …Consultez aussi notre agenda des tirs ». Demande plus de travail, **reporté**. Solution simple pour plus tard : définir dans `templates/meeting/index.html.twig` un `page_seo_description` avec une phrase plus courte (moins de 160 caractères), par exemple : « Résultats des tirs aux plaquettes des Gais Carabiniers de Bernissart : classements par rencontre et par catégorie. »
- **PDF du calendrier absent du sitemap.** L'ancien sitemap contenait `calendrier-gc-bernissart_2026.pdf`. Si on veut l'indexer, ajouter le PDF de l'année en cours (`calendrier-gc-bernissart_2027.pdf`) dans `SitemapSubscriber`. Pas indispensable.
- **Fichiers `*:Zone.Identifier` versionnés** (métadonnées Windows de téléchargement) : 70 fichiers dans le dépôt, dont 33 dans `public/`. À supprimer avec `git rm` et à ajouter à `.gitignore` (`*:Zone.Identifier`).

---

## 10. Corrections rapides (moins de 15 minutes chacune)

Toutes les remarques des sections précédentes qui se règlent vite, avec la marche à suivre exacte. À faire dans une branche dédiée (par exemple `chore/quick-wins`), sauf indication contraire. Lancer `php bin/phpunit` après chaque correction.

### 10.1 `UX_MAP_DSN` dans `.env` + test de `/contact` — ✅ fait
> `UX_MAP_DSN=leaflet://default` ajouté à `.env` ; `/contact` testé par `SeoMetadataTest::testContactPageUsesTheConfiguredClubDetails` (h1, canonical sans paramètre, JSON-LD avec email et téléphone).

Voir 9.4. Dans `.env` :
```dotenv
UX_MAP_DSN=leaflet://default
```
Dans `tests/Controller/PublicPagesTest.php`, ajouter au `publicPages()` :
```php
'contact' => ['/contact', 'Contact'],
```
(adapter le texte attendu au `h1` réel de la page).

### 10.2 Meta description courte pour `/resultats-tir-aux-plaquettes` — ✅ fait
> `page_seo_description` ajouté dans `templates/meeting/index.html.twig` ; test remplacé par `SeoMetadataTest::testResultsUseACompleteDescriptionAcrossMetadata`.

Voir 9.5. Dans `templates/meeting/index.html.twig`, juste après le bloc `page_summary` (l.23) :
```twig
{% block page_seo_description %}Résultats des tirs aux plaquettes des Gais Carabiniers de Bernissart : classements par rencontre et par catégorie.{% endblock %}
```
Moins de 160 caractères, phrase complète. `SeoMetadataTest::testResultsDescriptionDoesNotExposeEscapedApostrophes` vérifie `l'année` : adapter cette assertion à la nouvelle phrase (par exemple `assertStringContainsString('plaquettes', $description)`), en gardant la vérification que `og:description` et `twitter:description` sont identiques.

### 10.3 `location` dans le JSON-LD des événements (≈ 15 min) — ⏳ en attente
> En attente de la réponse à la question de 9.3 (tous les événements ont-ils lieu au club ?).

Voir 9.3. **Seulement si tous les événements ont lieu au club.** Code et test fournis en 9.3.

### 10.4 `telephone` et `email` dans le JSON-LD de contact — ✅ fait
> Ajoutés dans `templates/club/contact.html.twig` (`telephone` via `tel_href`), couverts par le test de contact.

Dans `templates/club/contact.html.twig`, après la construction de `jsonLd` (l.24) :
```twig
{% if club and club.phoneNumber %}
    {% set jsonLd = jsonLd|merge({'telephone': '+' ~ (club.phoneNumber|tel_href|trim('+'))}) %}
{% endif %}
{% if club and club.email %}
    {% set jsonLd = jsonLd|merge({'email': club.email}) %}
{% endif %}
```
Vérifier que le numéro en base est au format international (`+32…`). Sinon, adapter (ou utiliser `club.phoneNumber` tel quel).

### 10.5 Supprimer les fichiers `*:Zone.Identifier` (≈ 2 min)
Voir 9.5.
```bash
git ls-files -z | grep -z 'Zone.Identifier$' | xargs -0 git rm --cached --quiet
find . -name '*:Zone.Identifier' -not -path './vendor/*' -not -path './node_modules/*' -delete
echo '*:Zone.Identifier' >> .gitignore
```

### 10.6 `.gitattributes` pour imposer les fins de ligne LF (≈ 1 min)
Voir 5.1. Créer `.gitattributes` à la racine :
```gitattributes
* text=auto eol=lf
```
puis `git add --renormalize .` et vérifier avec `git status` que seuls des fichiers en CRLF apparaissent.

### 10.7 Route `app_default` inexistante dans `RegistrationController` (≈ 2 min)
Voir 8.5. Dans `src/Controller/RegistrationController.php`, l.58 et l.93, remplacer :
```php
return $this->redirectToRoute('app_default');
```
par :
```php
return $this->redirectToRoute('admin');
```
(ou `app_home`).

### 10.8 Dépréciation `User::eraseCredentials()` (≈ 2 min)
Avertissement Symfony 7.3 affiché par `DatabaseAdminLoginTest`. Dans `src/Entity/User.php` (l.99), la méthode est vide : ajouter l'attribut :
```php
#[\Deprecated]
public function eraseCredentials(): void
{
}
```
Relancer `php bin/phpunit` : l'avertissement `eraseCredentials()` doit disparaître. L'autre (`LazyGhostTrait`) vient d'une bibliothèque, il n'y a rien à faire dans le projet.

### 10.9 PDF du calendrier dans le sitemap — ✅ fait
> Paramètre `app.calendar_year` (`config/services.yaml`, actuellement 2027), exposé à Twig (`calendar_year`) et injecté dans `SitemapSubscriber`. Le lien de l'agenda, la carte du calendrier de l'accueil et le sitemap utilisent la même année. Test : `SeoMetadataTest::testTheCalendarLinkedInTheAgendaIsInTheSitemap`. **Chaque saison : déposer le nouveau PDF dans `public/` et changer `app.calendar_year`.**

Voir 9.5. Seulement si on veut que Google indexe le PDF. Dans `SitemapSubscriber::populate()`, ajouter l'URL absolue de `calendrier-gc-bernissart_2027.pdf` dans la section `default` (`new UrlConcrete($router->generate('app_home', [], UrlGeneratorInterface::ABSOLUTE_URL).'calendrier-gc-bernissart_2027.pdf')`). Penser à changer l'année chaque saison, ou à la lire depuis un paramètre.

### 10.10 Vérifications rapides en production (≈ 10 min au total)
- [ ] `data/standings_2025.php` présent sur le serveur (7.3).
- [ ] `UX_MAP_DSN` défini (9.4).
- [ ] `public/sitemap.xml` supprimé, `/sitemap.xml` et `/robots.txt` accessibles (9.2).
- [ ] `canonical` en `https://` (9.2).
- [ ] Connexion avec le compte admin (8.4).
- [ ] **Changer le mot de passe de la copie de production** utilisée pour les tests, s'il est identique à celui de la production (7.5).

### Non retenu ici (demande plus de travail)
- Schéma Doctrine pas synchronisé avec la base (7.2) : nécessite une migration réfléchie.
- Emojis Facebook chargés depuis `static.xx.fbcdn.net` (7.4) : nécessite de retraiter le contenu des événements.
- Passage de `@dataProvider` aux attributs PHPUnit : seulement lors d'une montée en PHPUnit 10+.

---

## 11. Vérification du site en production (https://gc-bernissart.be)

Contrôle du 2026-12-14, à 04:20 environ (heure belge), en lecture seule avec `curl`. La version en ligne est bien la dernière (nouvelle carte calendrier, `telephone`/`email` dans le JSON-LD de contact, `/classement` en 301).

### 11.1 Ce qui est OK
- Pages principales en 200 : `/`, `/faq`, `/contact`, `/competitions-tir-sportif/agenda`, `/resultats-tir-aux-plaquettes`, `/classement/standard`, `/login`, `/politique-de-confidentialite`, PDF `calendrier-gc-bernissart_2027.pdf`.
- `/admin` redirige vers `/login` (302). Une page inexistante renvoie 404.
- Redirections 301 : `/classement` → `/classement/standard`, `/agenda` → `/competitions-tir-sportif/agenda`, `/resultats-tir-aux-plaquettes/{slug}` → `…/{slug}/standard`.
- `<head>` correct en https : `canonical` et `og:url` en `https://gc-bernissart.be/…` et sans paramètres (`?utm_source=…` ignoré), descriptions sans double échappement, `og:image` en URL absolue https, `/login` en `noindex`.
- Formulaire de connexion : jeton CSRF présent (129 caractères).
- JSON-LD valide sur `/contact` (`SportsActivityLocation`, avec `telephone` et `email`) et sur les événements (`Event`, descriptions décodées).
- `robots.txt` correct, il pointe vers le sitemap.
- Les 71 URLs du sitemap répondent toutes en 200, sans doublon.

### 11.2 ✅ Le sitemap en ligne était figé au 7 novembre — corrigé
> **Revérifié le 2026-12-14 à 04:26 :** les 6 fichiers sont servis par Symfony (`text/xml; charset=UTF-8`, plus de `last-modified` du 7 novembre). 79 URLs (7 `default` dont le PDF 2027, 1 `post`, 5 `category`, 40 `meeting`, 26 `facebook_event`), toutes en 200, sans doublon, toutes en `https://gc-bernissart.be`. Les 8 nouvelles URLs : le PDF, l'événement `tir-du-mois-de-decembre-2026` et les résultats de 3 rencontres de novembre et décembre 2026. Tous les événements liés depuis l'agenda sont maintenant dans le sitemap.

`/sitemap.xml` (l'index) est bien généré par Symfony, mais **les 5 parties sont des fichiers statiques présents sur le serveur** : `public/sitemap.default.xml`, `sitemap.post.xml`, `sitemap.category.xml`, `sitemap.meeting.xml`, `sitemap.facebook_event.xml`. Ils datent tous du `Sat, 07 Nov 2026 16:11:42 GMT` (`content-type: application/xml`), sans doute d'un ancien `presta:sitemaps:dump`. Apache les sert directement, à la place des routes Symfony.

Conséquences :
- les contenus ajoutés après le 7 novembre manquent : par exemple `/competitions-tir-sportif/agenda/tir-du-mois-de-decembre-2026`, lié depuis l'agenda mais absent du sitemap ;
- le PDF du calendrier (10.9) n'apparaît pas ;
- le sitemap ne se mettra **jamais** à jour.

Ces fichiers ne sont pas dans le dépôt : ils n'existent que sur le serveur.

**Correction (2 min) :** supprimer sur le serveur `public/sitemap.*.xml` (garder **aucun** fichier `sitemap*.xml` dans `public/`), puis vider le cache (`php bin/console cache:clear --env=prod`). Vérifier ensuite :
```bash
curl -sI https://gc-bernissart.be/sitemap.default.xml | grep -i content-type   # doit être text/xml; charset=UTF-8 (Symfony), sans last-modified du 7 nov.
curl -s https://gc-bernissart.be/sitemap.default.xml | grep calendrier         # le PDF doit apparaître
```
Ne plus lancer `presta:sitemaps:dump` en production, ou alors à chaque déploiement et après chaque ajout de contenu.

### 11.3 ✅ Le site répondait aussi en http et en www, sans redirection — corrigé
> **Corrigé et revérifié le 2026-12-14.** Certificat Let's Encrypt régénéré : il couvre `gc-bernissart.be`, `www.gc-bernissart.be`, `gcbernissart.be` et `www.gcbernissart.be`. Redirection ajoutée en tête de `public/.htaccess` sur le serveur :
> ```apache
> RewriteEngine On
> RewriteCond %{HTTPS} off [OR]
> RewriteCond %{HTTP_HOST} !^gc-bernissart\.be$ [NC]
> RewriteRule ^ https://gc-bernissart.be%{REQUEST_URI} [L,R=301]
> ```
> Les 7 variantes (`http`, `www`, `gcbernissart.be`, en http et https) renvoient une **301** vers `https://gc-bernissart.be/…`, avec le chemin et les paramètres conservés. `https://gc-bernissart.be` répond en 200. Les chaînes de redirection restent courtes (`http://www…/classement` → `https://gc-bernissart.be/classement` → `/classement/standard`).
> ⚠️ Une première version sans `[L,R=301]` produisait une **302 avec une destination vide** (page Apache « The document has moved here ») : ces options sont indispensables.
> ✅ **`public/.htaccess` est maintenant versionné** (identique à la version du serveur, avec un commentaire en tête). Attention : la règle redirige **tout** nom d'hôte autre que `gc-bernissart.be`. Si un jour le projet est servi par Apache en local ou sur un environnement de préproduction, il faudra restreindre la condition aux domaines de production.
> Reste à faire : soumettre `https://gc-bernissart.be/sitemap.xml` dans Google Search Console (propriété `https://gc-bernissart.be` ou propriété de domaine).

| URL | Résultat | `canonical` annoncé |
|---|---|---|
| `https://gc-bernissart.be/faq` | 200 | `https://gc-bernissart.be/faq` ✅ |
| `http://gc-bernissart.be/faq` | **200** (pas de redirection) | `http://gc-bernissart.be/faq` ❌ |
| `http://www.gc-bernissart.be/faq` | **200** (pas de redirection) | `http://www.gc-bernissart.be/faq` ❌ |
| `https://www.gc-bernissart.be/` | **échec de connexion** (pas de certificat pour `www`) | — |
| `https://gcbernissart.be/faq` (second domaine, sans tiret) | **200** | `https://gcbernissart.be/faq` ❌ |
| `http://gcbernissart.be/faq` | **200** | `http://gcbernissart.be/faq` ❌ |

Certificat SSL actuel : `gc-bernissart.be` et `gcbernissart.be` uniquement. `www.gc-bernissart.be` pointe vers le même serveur (même IP), mais reçoit le certificat par défaut d'Infomaniak (`preview.infomaniak.website`), d'où l'échec de connexion. Le site existe donc en **au moins 5 copies indexables** : `https://gc-bernissart.be` (la bonne), `http://gc-bernissart.be`, `http://www.gc-bernissart.be`, `https://gcbernissart.be` et `http://gcbernissart.be`.

Le `canonical` est construit à partir de la requête. Chaque variante se déclare donc elle-même canonique : Google peut voir trois copies du site. Le sitemap servi en `http://www` contient lui aussi des URLs `http://www…`. Ce problème existait déjà avant la branche (l'ancien `canonical` utilisait `app.request.uri`), mais il faut le corriger.

**Correction recommandée, au niveau du serveur (Infomaniak, Apache) :**
1. Dans le panneau Infomaniak, activer **« Forcer HTTPS »** pour le site, et ajouter `www.gc-bernissart.be` au certificat SSL (ou supprimer l'entrée DNS `www` si elle ne sert pas).
   Rediriger aussi `gcbernissart.be` (et `www.gcbernissart.be`) en 301 vers `https://gc-bernissart.be`, plutôt que de le servir comme un second site.
2. Rediriger en 301 vers `https://gc-bernissart.be`. Si le panneau ne le permet pas, dans le `.htaccess` de `public/` (à placer **avant** la réécriture vers `index.php`) :
```apache
RewriteEngine On
RewriteCond %{HTTPS} off [OR]
RewriteCond %{HTTP_HOST} !^gc-bernissart\.be$ [NC]
RewriteRule ^ https://gc-bernissart.be%{REQUEST_URI} [L,R=301]
```
3. Vérifier :
```bash
curl -sI http://gc-bernissart.be/faq | grep -iE '^(HTTP|location)'       # 301 -> https://gc-bernissart.be/faq
curl -sI http://www.gc-bernissart.be/faq | grep -iE '^(HTTP|location)'   # 301 -> https://gc-bernissart.be/faq
```
4. Dans Google Search Console, utiliser la propriété `https://gc-bernissart.be` (ou une propriété de domaine) et soumettre `https://gc-bernissart.be/sitemap.xml`.

En complément (optionnel), on peut forcer l'hôte et le schéma des URLs absolues côté Symfony (`framework.router.default_uri: 'https://gc-bernissart.be'`) et générer le `canonical` à partir de cette valeur plutôt que de la requête. La redirection serveur reste la vraie correction.

### 11.4 Rappels déjà connus, confirmés en ligne
- JSON-LD des événements sans `location` (9.3, en attente de la réponse sur le lieu des événements).
- Emojis chargés depuis `static.xx.fbcdn.net` dans certaines descriptions d'événements (7.4), par exemple 4 sur `tir-public-de-novembre-2025`.
