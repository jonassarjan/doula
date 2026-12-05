<?php
require_once __DIR__ . '/Database.php';
$countryList = require __DIR__ . '/countries.php';
$baseUrl = rtrim(getenv('APP_BASE_URL') ?: '', '/');

$name             = trim($_GET['name']    ?? '');
$country          = trim($_GET['country'] ?? '');
$city             = trim($_GET['city']    ?? '');
$selectedCat      = (int)($_GET['type'] ?? 0);           // 0 = any type of doula
$lgbtq            = $_GET['lgbtq'] ?? 'not_specified';    // not_specified = wildcard
if (!in_array($lgbtq, ['yes', 'no', 'not_specified'], true)) $lgbtq = 'not_specified';
$onlineOnly       = !empty($_GET['online']);
$selectedHeritage = (int)($_GET['heritage'] ?? 0);       // 0 = any heritage

$selectedLangs    = array_values(array_filter(array_map('intval', (array)($_GET['lang'] ?? []))));

$allCategories = Database::query('SELECT id, name FROM categories ORDER BY id');
// "Other" / "Prefer not to say" are not searchable (is_searchable = 0)
$allHeritages  = Database::query('SELECT id, name FROM heritages WHERE is_searchable = 1 ORDER BY sort_order, id');
if (!in_array($selectedHeritage, array_map('intval', array_column($allHeritages, 'id')), true)) $selectedHeritage = 0;
// Only offer languages that at least one active doula speaks
$allLanguages  = Database::query('
    SELECT DISTINCT l.id, l.name
    FROM languages l
    JOIN doula_language dl ON dl.language_id = l.id
    JOIN doulas d          ON d.id = dl.doula_id AND d.is_active = 1 AND d.is_pending = 0
    ORDER BY l.name
');

$where  = 'WHERE d.is_active = 1 AND d.is_pending = 0';   // only approved, active doulas are public
$params = [];

if ($name !== '') {
    $where   .= ' AND d.name LIKE ?';
    $params[] = '%' . $name . '%';
}
if ($country !== '') {
    $where   .= ' AND d.country LIKE ?';
    $params[] = '%' . $country . '%';
}
if ($city !== '') {
    $where   .= ' AND d.city LIKE ?';
    $params[] = '%' . $city . '%';
}
if ($selectedCat > 0) {
    $where   .= ' AND d.id IN (SELECT doula_id FROM doula_category WHERE category_id = ?)';
    $params[] = $selectedCat;
}
if ($lgbtq !== 'not_specified') {
    $where   .= ' AND d.lgbtq_affirming = ?';
    $params[] = $lgbtq;
}
if ($selectedLangs) {
    // Match doulas who speak ANY of the selected languages
    $placeholders = implode(',', array_fill(0, count($selectedLangs), '?'));
    $where       .= " AND d.id IN (SELECT doula_id FROM doula_language WHERE language_id IN ($placeholders))";
    $params       = array_merge($params, $selectedLangs);
}
if ($onlineOnly) {
    $where .= ' AND d.online_sessions = 1';
}
if ($selectedHeritage > 0) {
    $where   .= ' AND d.heritage_id = ?';
    $params[] = $selectedHeritage;
}

$doulas = Database::query("
    SELECT d.id, d.name, d.photo, d.bio, d.certifications, d.city, d.country,
           d.latitude, d.longitude, d.email, d.phone, d.website,
           d.years_experience, d.lgbtq_affirming, d.online_sessions,
           h.name AS heritage_name,
           GROUP_CONCAT(DISTINCT l.name   ORDER BY l.name   SEPARATOR ', ') AS language_list,
           GROUP_CONCAT(DISTINCT cat.name ORDER BY cat.id   SEPARATOR ', ') AS category_list
    FROM doulas d
    LEFT JOIN doula_language dl  ON dl.doula_id  = d.id
    LEFT JOIN languages l        ON l.id          = dl.language_id
    LEFT JOIN doula_category dc  ON dc.doula_id  = d.id
    LEFT JOIN categories cat     ON cat.id        = dc.category_id
    LEFT JOIN heritages h        ON h.id          = d.heritage_id
    $where
    GROUP BY d.id
    ORDER BY d.name
", $params);

$mapData = json_encode(
    array_map(fn($d) => [
        'id'      => (int)$d['id'],
        'name'    => $d['name'],
        'city'    => $d['city'],
        'country' => $d['country'],
        'lat'     => (float)$d['latitude'],
        'lng'     => (float)$d['longitude'],
        'email'   => $d['email']   ?? '',
        'phone'   => $d['phone']   ?? '',
        'website' => $d['website'] ?? '',
        'langs'  => $d['language_list']  ?? '',
        'cats'   => $d['category_list']  ?? '',
        'photo'  => $d['photo']          ?? '',
        'years'  => $d['years_experience'] ?? '',
        'bio'    => $d['bio']            ?? '',
        'certs'  => $d['certifications'] ?? '',
        'lgbtq'  => $d['lgbtq_affirming'] ?? 'not_specified',
        'online' => (bool)$d['online_sessions'],
        // "Prefer not to say" is not shown publicly; "Other" is
        'heritage' => ($d['heritage_name'] && $d['heritage_name'] !== 'Prefer not to say') ? $d['heritage_name'] : '',
    ], $doulas),
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
);

$isFiltered = $name || $country || $city || $selectedCat || $lgbtq !== 'not_specified' || $onlineOnly || $selectedLangs || $selectedHeritage;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Find a Death Doula — Death Doula Registry</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" rel="stylesheet">

    <style>
        /* --- Layout -------------------------------------------------- */
        html, body {
            height: 100%;
            overflow: hidden;
            background: #f5f6fa;
        }
        .page-wrapper {
            height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .content-row {
            flex: 1;
            overflow: hidden;
            display: flex;
            gap: .75rem;
            padding: .75rem;
            min-height: 0;
        }

        /* --- List panel ---------------------------------------------- */
        .list-panel {
            width: 380px;
            flex-shrink: 0;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        .list-scroll {
            flex: 1;
            overflow-y: auto;
            padding-right: 2px;
        }
        .list-scroll::-webkit-scrollbar { width: 4px; }
        .list-scroll::-webkit-scrollbar-thumb { background: #ccc; border-radius: 4px; }

        /* --- Map panel ----------------------------------------------- */
        .map-panel {
            flex: 1;
            min-width: 0;
        }
        #map {
            width: 100%;
            height: 100%;
            border-radius: .5rem;
            box-shadow: 0 1px 6px rgba(0,0,0,.1);
        }

        /* --- Doula card ---------------------------------------------- */
        .doula-card {
            border: 2px solid transparent;
            border-radius: .5rem;
            background: #fff;
            box-shadow: 0 1px 3px rgba(0,0,0,.07);
            cursor: pointer;
            transition: border-color .15s, box-shadow .15s;
            margin-bottom: .5rem;
        }
        .doula-card:hover { box-shadow: 0 3px 10px rgba(0,0,0,.12); }
        .doula-card.active { border-color: #212529; }
        .doula-avatar {
            width: 52px; height: 52px;
            border-radius: 50%;
            object-fit: cover;
            flex-shrink: 0;
        }
        .doula-avatar-placeholder {
            width: 52px; height: 52px;
            border-radius: 50%;
            background: #e9ecef;
            display: flex; align-items: center; justify-content: center;
            color: #adb5bd; font-size: 1.3rem;
            flex-shrink: 0;
        }

        /* --- Header -------------------------------------------------- */
        .site-header {
            background: #212529;
            color: #fff;
            padding: .75rem 1rem;
            display: flex;
            align-items: center;
            gap: 1.5rem;
            flex-wrap: wrap;
        }
        .site-header .brand { font-weight: 600; font-size: 1.1rem; white-space: nowrap; }
        .site-header .tagline { font-size: .8rem; color: #adb5bd; margin-top: 1px; }

        /* --- Search bar --------------------------------------------- */
        .search-bar {
            background: #fff;
            border-bottom: 1px solid #e9ecef;
            padding: .5rem .75rem;
        }

        /* --- Result count ------------------------------------------- */
        .list-meta {
            font-size: .8rem;
            color: #6c757d;
            padding: .25rem .25rem .4rem;
        }

        /* --- Leaflet popup ------------------------------------------ */
        .lf-popup { min-width: 170px; font-family: inherit; }
        .lf-popup-name { font-weight: 600; font-size: .9rem; margin-bottom: 2px; }
        .lf-popup-loc  { color: #666; font-size: .8rem; margin-bottom: 4px; }
        .lf-popup-langs { color: #888; font-size: .75rem; margin-bottom: 8px; }
        .lf-popup-links { display: flex; flex-wrap: wrap; gap: 5px; }
        .lf-popup-links a {
            font-size: .75rem; padding: 2px 8px;
            border: 1px solid #dee2e6; border-radius: 4px;
            text-decoration: none; color: #212529;
        }
        .lf-popup-links a:hover { background: #f8f9fa; }

        /* --- Locate button (Leaflet control) ------------------------ */
        .locate-btn {
            background: #fff;
            border: none;
            border-radius: 4px;
            padding: 6px 10px;
            cursor: pointer;
            font-size: .82rem;
            color: #333;
            white-space: nowrap;
            box-shadow: 0 1px 5px rgba(0,0,0,.25);
            display: flex;
            align-items: center;
            gap: 5px;
            line-height: 1.4;
        }
        .locate-btn:hover { background: #f8f9fa; }
        .locate-btn:disabled { opacity: .6; cursor: default; }
        /* User location dot */
        .user-dot {
            width: 14px; height: 14px;
            background: #0d6efd;
            border: 2px solid #fff;
            border-radius: 50%;
            box-shadow: 0 0 0 3px rgba(13,110,253,.35);
        }

        /* --- Mobile ------------------------------------------------- */
        @media (max-width: 767px) {
            html, body { overflow: auto; }
            .page-wrapper { height: auto; }
            .content-row {
                flex-direction: column;
                overflow: visible;
                height: auto;
            }
            .list-panel { width: 100%; }
            .list-scroll { max-height: 50vh; }
            .map-panel  { height: 320px; }
            #map        { height: 320px; }
            .mobile-toggle { display: flex !important; }
        }
        .mobile-toggle { display: none; }

        /* --- Language multiselect (Tom Select) ---------------------- */
        .lang-filter { min-width: 160px; max-width: 260px; }
        /* Match Bootstrap's form-control-sm height (31px) like the other search fields */
        /* The wrapper (.form-control-sm) carries the 1px border, so the inner
           control is 29px: 21px line + 2 × 4px padding. */
        .lang-filter .ts-wrapper.form-control-sm { min-height: 0; }
        .lang-filter .ts-wrapper.multi .ts-control,
        .lang-filter .ts-wrapper.multi.has-items .ts-control {
            min-height: calc(1.5em + .5rem);
            padding: .25rem .5rem !important;
            font-size: .875rem;
            line-height: 1.5;
            align-items: center;
        }
        .lang-filter .ts-wrapper.multi .ts-control > input {
            min-height: 0;
            margin: 0 !important;
            padding: 0;
            line-height: 1.5;
            font-size: .875rem;
        }
        .lang-filter .ts-wrapper.multi .ts-control > .item {
            margin: 2px 4px 2px 0;
            padding: 0 4px;
            font-size: .75rem;
            line-height: 1.4;
        }
        .lang-filter .ts-dropdown { color: #212529; font-size: .875rem; }
    </style>
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
</head>
<body>
<div class="page-wrapper">

    <!-- Header -->
    <div class="site-header">
        <div>
            <div class="brand"><i class="bi bi-heart-pulse me-1"></i> Death Doula Registry</div>
            <div class="tagline">Find a death doula near you</div>
        </div>

        <!-- Search -->
        <form method="GET" class="d-flex flex-wrap gap-2 align-items-center flex-grow-1">
            <select name="type" class="form-select form-select-sm" style="max-width:220px;"
                    aria-label="Type of doula" title="Type of doula">
                <option value="">Type of doula: Any</option>
                <?php foreach ($allCategories as $cat): ?>
                <option value="<?= $cat['id'] ?>" <?= (int)$cat['id'] === $selectedCat ? 'selected' : '' ?>>
                    <?= htmlspecialchars($cat['name']) ?>
                </option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="name" class="form-control form-control-sm"
                   placeholder="Name" style="max-width:150px;"
                   value="<?= htmlspecialchars($name) ?>">
            <input type="text" name="country" class="form-control form-control-sm"
                   placeholder="Country" style="max-width:130px;"
                   value="<?= htmlspecialchars($country) ?>"
                   list="country-options" autocomplete="off">
            <datalist id="country-options">
                <?php foreach ($countryList as $c): ?>
                <option value="<?= htmlspecialchars($c) ?>">
                <?php endforeach; ?>
            </datalist>
            <input type="text" name="city" class="form-control form-control-sm"
                   placeholder="City" style="max-width:130px;"
                   value="<?= htmlspecialchars($city) ?>">
            <div class="lang-filter">
                <select name="lang[]" id="langSelect" multiple aria-label="Languages" placeholder="Languages"
                        class="form-control form-control-sm">
                    <?php foreach ($allLanguages as $l): ?>
                    <option value="<?= $l['id'] ?>" <?= in_array((int)$l['id'], $selectedLangs, true) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($l['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <select name="lgbtq" class="form-select form-select-sm" style="max-width:230px;"
                    aria-label="LGBTQIA+ affirming">
                <?php foreach (['not_specified' => 'Not specified', 'yes' => 'Yes', 'no' => 'No'] as $val => $label): ?>
                <option value="<?= $val ?>" <?= $lgbtq === $val ? 'selected' : '' ?>>LGBTQIA+ affirming: <?= $label ?></option>
                <?php endforeach; ?>
            </select>
            <select name="heritage" class="form-select form-select-sm" style="max-width:230px;"
                    aria-label="Shared heritage / cultural background" title="Shared heritage / cultural background">
                <option value="">Heritage: Any</option>
                <?php foreach ($allHeritages as $h): ?>
                <option value="<?= $h['id'] ?>" <?= (int)$h['id'] === $selectedHeritage ? 'selected' : '' ?>>
                    <?= htmlspecialchars($h['name']) ?>
                </option>
                <?php endforeach; ?>
            </select>
            <div class="form-check mb-0 text-nowrap">
                <input type="checkbox" class="form-check-input" name="online" value="1" id="online"
                       <?= $onlineOnly ? 'checked' : '' ?>>
                <label class="form-check-label small" for="online">Online sessions available</label>
            </div>
            <button type="submit" class="btn btn-sm btn-light">
                <i class="bi bi-search"></i> Search
            </button>
            <?php if ($isFiltered): ?>
            <a href="<?= $baseUrl ?>/" class="btn btn-sm btn-outline-light">
                <i class="bi bi-x"></i> Clear
            </a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Mobile list/map toggle -->
    <div class="mobile-toggle gap-0 p-2">
        <button class="btn btn-sm btn-outline-dark active flex-grow-1 rounded-end-0" id="btnList" onclick="mobileView('list')">
            <i class="bi bi-list-ul me-1"></i> List
        </button>
        <button class="btn btn-sm btn-outline-dark flex-grow-1 rounded-start-0" id="btnMap" onclick="mobileView('map')">
            <i class="bi bi-map me-1"></i> Map
        </button>
    </div>

    <!-- Content -->
    <div class="content-row">

        <!-- List panel -->
        <div class="list-panel" id="listPanel">
            <div class="list-meta">
                <?php if ($isFiltered): ?>
                    <?php if (count($doulas) === 0): ?>
                    No doulas match your search
                    <?php else: ?>
                    <?= count($doulas) ?> doula<?= count($doulas) !== 1 ? 's match' : ' matches' ?> your search
                    <?php endif; ?>
                <?php else: ?>
                    <?= count($doulas) ?> doula<?= count($doulas) !== 1 ? 's' : '' ?> registered
                <?php endif; ?>
            </div>
            <div class="list-scroll">
                <?php if (empty($doulas)): ?>
                <div class="text-center text-muted py-5">
                    <i class="bi bi-search" style="font-size:2rem;"></i>
                    <p class="mt-2 small mb-1">No doulas match your search.</p>
                    <p class="small">Try removing a filter or searching a wider area.</p>
                    <a href="<?= $baseUrl ?>/" class="btn btn-sm btn-outline-secondary">Clear filters</a>
                </div>
                <?php else: ?>
                <?php foreach ($doulas as $d): ?>
                <div class="doula-card p-3 d-flex gap-3"
                     data-id="<?= $d['id'] ?>"
                     onclick="selectDoula(<?= $d['id'] ?>)">

                    <?php if ($d['photo']): ?>
                    <img src="<?= $baseUrl ?>/uploads/<?= htmlspecialchars($d['photo']) ?>"
                         class="doula-avatar" alt="">
                    <?php else: ?>
                    <div class="doula-avatar-placeholder"><i class="bi bi-person-fill"></i></div>
                    <?php endif; ?>

                    <div class="flex-grow-1 min-width-0">
                        <div class="fw-semibold text-truncate"><?= htmlspecialchars($d['name']) ?></div>
                        <div class="text-muted small">
                            <?= htmlspecialchars($d['city']) ?>, <?= htmlspecialchars($d['country']) ?>
                            <?php if ($d['years_experience']): ?>
                            · <?= (int)$d['years_experience'] ?> yr<?= $d['years_experience'] != 1 ? 's' : '' ?>
                            <?php endif; ?>
                        </div>

                        <?php if ($d['category_list']): ?>
                        <div class="mt-1">
                            <?php foreach (explode(', ', $d['category_list']) as $cat): ?>
                            <span class="badge fw-normal" style="font-size:.7rem;background:#e8f0fe;color:#1a56c4;">
                                <?= htmlspecialchars(trim($cat)) ?>
                            </span>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>

                        <?php if ($d['lgbtq_affirming'] === 'yes' || $d['online_sessions']): ?>
                        <div class="mt-1">
                            <?php if ($d['lgbtq_affirming'] === 'yes'): ?>
                            <span class="badge fw-normal" style="font-size:.7rem;background:#f3e8fd;color:#6f2dbd;">
                                <i class="bi bi-rainbow"></i> LGBTQIA+ affirming
                            </span>
                            <?php endif; ?>
                            <?php if ($d['online_sessions']): ?>
                            <span class="badge fw-normal" style="font-size:.7rem;background:#e6f4ea;color:#1e7b3a;">
                                <i class="bi bi-camera-video"></i> Online sessions
                            </span>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <?php if ($d['language_list']): ?>
                        <div class="mt-1">
                            <?php foreach (explode(', ', $d['language_list']) as $lang): ?>
                            <span class="badge bg-light text-dark border fw-normal" style="font-size:.7rem;">
                                <?= htmlspecialchars(trim($lang)) ?>
                            </span>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>

                        <div class="mt-2 d-flex flex-wrap gap-1">
                            <?php if ($d['website']): ?>
                            <a href="<?= htmlspecialchars($d['website']) ?>" target="_blank" rel="noreferrer"
                               class="btn btn-xs btn-outline-secondary py-0 px-2" style="font-size:.75rem;"
                               onclick="event.stopPropagation()">
                                <i class="bi bi-globe2 me-1"></i>Website
                            </a>
                            <?php endif; ?>
                            <?php if ($d['email']): ?>
                            <a href="mailto:<?= htmlspecialchars($d['email']) ?>"
                               class="btn btn-xs btn-outline-secondary py-0 px-2" style="font-size:.75rem;"
                               onclick="event.stopPropagation()">
                                <i class="bi bi-envelope me-1"></i>Email
                            </a>
                            <?php endif; ?>
                            <?php if ($d['phone']): ?>
                            <a href="tel:<?= htmlspecialchars($d['phone']) ?>"
                               class="btn btn-xs btn-outline-secondary py-0 px-2" style="font-size:.75rem;"
                               onclick="event.stopPropagation()">
                                <i class="bi bi-telephone me-1"></i>Phone
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Map panel -->
        <div class="map-panel" id="mapPanel">
            <div id="map"></div>
        </div>

    </div><!-- .content-row -->
</div><!-- .page-wrapper -->

<!-- Doula profile panel -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="doulaProfile"
     data-bs-scroll="true" data-bs-backdrop="false"
     style="width:min(440px,100vw); box-shadow:-4px 0 24px rgba(0,0,0,.15);">
    <div class="offcanvas-header border-bottom">
        <h6 class="offcanvas-title fw-semibold" id="doulaProfileTitle"></h6>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body" id="doulaProfileBody"></div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script>
new TomSelect('#langSelect', {
    plugins: ['remove_button'],
    placeholder: 'Languages',
    hidePlaceholder: true,
    maxOptions: null,
});
</script>
<script>
const doulas  = <?= $mapData ?>;
const markers = {};

// --- Map init ---------------------------------------------------------
const map = L.map('map', { zoomControl: true });

L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
}).addTo(map);

// --- HTML escape helpers (for popup content) -------------------------
function esc(s) {
    return String(s ?? '')
        .replace(/&/g,'&amp;').replace(/</g,'&lt;')
        .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// --- Add markers ------------------------------------------------------
doulas.forEach(d => {
    const links = [
        d.website ? `<a href="${esc(d.website)}" target="_blank" rel="noreferrer">Website</a>` : '',
        d.email   ? `<a href="mailto:${esc(d.email)}">Email</a>`   : '',
        d.phone   ? `<a href="tel:${esc(d.phone)}">Phone</a>`      : '',
    ].filter(Boolean).join('');

    const popup = `
        <div class="lf-popup">
            <div class="lf-popup-name">${esc(d.name)}</div>
            <div class="lf-popup-loc">${esc(d.city)}, ${esc(d.country)}</div>
            ${d.cats  ? `<div class="lf-popup-langs">${esc(d.cats)}</div>`  : ''}
            ${d.langs ? `<div class="lf-popup-langs">${esc(d.langs)}</div>` : ''}
            ${links   ? `<div class="lf-popup-links">${links}</div>` : ''}
        </div>`;

    const marker = L.marker([d.lat, d.lng])
        .addTo(map)
        .bindPopup(popup, { minWidth: 180 });

    // Clicking a pin behaves like clicking the doula in the list:
    // highlight + scroll the card, zoom in, open the popup and the profile panel.
    marker.on('click', () => {
        const card = document.querySelector(`.doula-card[data-id="${d.id}"]`);
        if (card) card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        selectDoula(d.id);
    });

    markers[d.id] = marker;
});

// --- Fit map to markers -----------------------------------------------
// Shows every doula in the current result set. Used on load and by the
// "Show all doulas" button.
function showAllDoulas(animate = false) {
    const opts = { animate, duration: 0.6 };
    if (doulas.length === 1) {
        animate ? map.flyTo([doulas[0].lat, doulas[0].lng], 12, opts)
                : map.setView([doulas[0].lat, doulas[0].lng], 12);
    } else if (doulas.length > 1) {
        const bounds = L.featureGroup(Object.values(markers)).getBounds().pad(0.15);
        animate ? map.flyToBounds(bounds, opts) : map.fitBounds(bounds);
    } else {
        animate ? map.flyTo([20, 0], 2, opts) : map.setView([20, 0], 2);
    }
}
showAllDoulas();
const overviewZoom = map.getZoom();

// --- Card → map interaction ------------------------------------------
function setActiveCard(id) {
    document.querySelectorAll('.doula-card').forEach(c => c.classList.remove('active'));
    const card = document.querySelector(`.doula-card[data-id="${id}"]`);
    if (card) card.classList.add('active');
}

let profileOffcanvas = null;

function selectDoula(id) {
    setActiveCard(id);
    const m = markers[id];
    if (m) {
        map.flyTo(m.getLatLng(), 13, { animate: true, duration: 0.6 });
        m.openPopup();
    }

    const d = doulas.find(x => x.id === id);
    if (!d) return;

    const photoHtml = d.photo
        ? `<img src="<?= $baseUrl ?>/uploads/${esc(d.photo)}" class="rounded-circle flex-shrink-0"
               style="width:72px;height:72px;object-fit:cover;" alt="">`
        : `<div class="rounded-circle bg-light d-flex align-items-center justify-content-center flex-shrink-0"
               style="width:72px;height:72px;">
               <i class="bi bi-person-fill text-secondary" style="font-size:1.8rem;"></i>
           </div>`;

    const catBadges = d.cats
        ? d.cats.split(', ').map(c =>
            `<span class="badge fw-normal" style="font-size:.72rem;background:#e8f0fe;color:#1a56c4;white-space:normal;text-align:left;">${esc(c.trim())}</span>`
          ).join(' ')
        : '';

    const langBadges = d.langs
        ? d.langs.split(', ').map(l =>
            `<span class="badge bg-light text-dark border fw-normal" style="font-size:.72rem;">${esc(l.trim())}</span>`
          ).join(' ')
        : '';

    const contactLinks = [
        d.website ? `<a href="${esc(d.website)}" target="_blank" rel="noreferrer"
                        class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-globe2 me-1"></i>Website</a>` : '',
        d.email   ? `<a href="mailto:${esc(d.email)}"
                        class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-envelope me-1"></i>Email</a>` : '',
        d.phone   ? `<a href="tel:${esc(d.phone)}"
                        class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-telephone me-1"></i>Phone</a>` : '',
    ].filter(Boolean).join('');

    const lgbtqLabel = { yes: 'Yes', no: 'No', not_specified: 'Not specified' }[d.lgbtq] || 'Not specified';
    const detailRows = [
        ['Type of doula',             d.cats ? esc(d.cats) : '—'],
        ['LGBTQIA+ affirming',        lgbtqLabel],
        ['Online sessions available', d.online ? 'Yes' : 'No'],
        ['Shared heritage / cultural background', d.heritage ? esc(d.heritage) : '—'],
        ['Years of experience',       d.years !== '' && d.years !== null ? esc(d.years) : '—'],
        ['Location',                  esc(d.city) + ', ' + esc(d.country)],
        ['Languages',                 d.langs ? esc(d.langs) : '—'],
        ['Email',   d.email   ? `<a href="mailto:${esc(d.email)}">${esc(d.email)}</a>` : '—'],
        ['Phone',   d.phone   ? `<a href="tel:${esc(d.phone)}">${esc(d.phone)}</a>`    : '—'],
        ['Website', d.website ? `<a href="${esc(d.website)}" target="_blank" rel="noreferrer" class="text-break">${esc(d.website)}</a>` : '—'],
    ];
    const detailsHtml = `
        <div class="mb-3">
            <div class="fw-medium small text-uppercase text-muted mb-1" style="letter-spacing:.05em;">Details</div>
            <dl class="row small mb-0">
                ${detailRows.map(([k, v]) => `
                <dt class="col-5 fw-normal text-muted">${k}</dt>
                <dd class="col-7 mb-1">${v}</dd>`).join('')}
            </dl>
        </div>`;

    const distHtml = userCoords ? (() => {
        const km = haversineKm(userCoords.lat, userCoords.lng, d.lat, d.lng);
        const label = km < 1 ? Math.round(km * 1000) + ' m' : Math.round(km) + ' km';
        return `<div class="small mb-1" style="color:#0d6efd;"><i class="bi bi-geo-alt-fill me-1"></i>${label} from you</div>`;
    })() : '';

    document.getElementById('doulaProfileTitle').textContent = d.name;

    document.getElementById('doulaProfileBody').innerHTML = `
        <div class="d-flex gap-3 align-items-center mb-3">
            ${photoHtml}
            <div>
                <div class="fw-semibold fs-6">${esc(d.name)}</div>
                <div class="text-muted small">${esc(d.city)}, ${esc(d.country)}</div>
                ${d.years ? `<div class="text-muted small">${esc(d.years)} year${d.years != 1 ? 's' : ''} experience</div>` : ''}
                ${distHtml}
            </div>
        </div>
        ${catBadges  ? `<div class="mb-3 d-flex flex-wrap gap-1">${catBadges}</div>`  : ''}
        ${d.bio ? `
        <div class="mb-3">
            <div class="fw-medium small text-uppercase text-muted mb-1" style="letter-spacing:.05em;">About</div>
            <div style="white-space:pre-line;font-size:.92rem;line-height:1.6;">${esc(d.bio)}</div>
        </div>` : ''}
        ${d.certs ? `
        <div class="mb-3">
            <div class="fw-medium small text-uppercase text-muted mb-1" style="letter-spacing:.05em;">Certifications</div>
            <div style="white-space:pre-line;font-size:.9rem;">${esc(d.certs)}</div>
        </div>` : ''}
        ${langBadges ? `
        <div class="mb-3">
            <div class="fw-medium small text-uppercase text-muted mb-1" style="letter-spacing:.05em;">Languages</div>
            <div class="d-flex flex-wrap gap-1">${langBadges}</div>
        </div>` : ''}
        ${detailsHtml}
        ${contactLinks ? `<div class="d-flex flex-wrap gap-2 mt-2">${contactLinks}</div>` : ''}
    `;

    if (!profileOffcanvas) {
        profileOffcanvas = new bootstrap.Offcanvas(document.getElementById('doulaProfile'));
    }
    profileOffcanvas.show();
}

// --- Nearest doula feature --------------------------------------------
let userCoords = null;
let userMarker = null;

function haversineKm(lat1, lng1, lat2, lng2) {
    const R = 6371;
    const dLat = (lat2 - lat1) * Math.PI / 180;
    const dLng = (lng2 - lng1) * Math.PI / 180;
    const a = Math.sin(dLat / 2) ** 2
            + Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180)
            * Math.sin(dLng / 2) ** 2;
    return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

function findNearestDoula() {
    if (!navigator.geolocation) {
        alert('Geolocation is not supported by your browser.');
        return;
    }
    const btn = document.getElementById('locateBtn');
    if (btn) { btn.disabled = true; btn.innerHTML = '<i class="bi bi-arrow-repeat"></i> Locating…'; }

    navigator.geolocation.getCurrentPosition(function(pos) {
        if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-geo-alt-fill"></i> Nearest doula'; }

        userCoords = { lat: pos.coords.latitude, lng: pos.coords.longitude };

        // Place / update user location marker
        const icon = L.divIcon({ className: '', html: '<div class="user-dot"></div>', iconSize: [14, 14], iconAnchor: [7, 7] });
        if (userMarker) map.removeLayer(userMarker);
        userMarker = L.marker([userCoords.lat, userCoords.lng], { icon, zIndexOffset: 1000 })
            .addTo(map)
            .bindPopup('<strong>You are here</strong>');

        if (!doulas.length) { alert('No doulas are listed yet.'); return; }

        // Find nearest by great-circle distance
        let nearest = null, minKm = Infinity;
        doulas.forEach(d => {
            const km = haversineKm(userCoords.lat, userCoords.lng, d.lat, d.lng);
            if (km < minKm) { minKm = km; nearest = d; }
        });

        // Fit map to show both points
        map.fitBounds(
            L.latLngBounds([[userCoords.lat, userCoords.lng], [nearest.lat, nearest.lng]]).pad(0.25)
        );

        // Open profile and highlight card
        selectDoula(nearest.id);
        const card = document.querySelector(`.doula-card[data-id="${nearest.id}"]`);
        if (card) card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

    }, function(err) {
        if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-geo-alt-fill"></i> Nearest doula'; }
        const msgs = {
            1: 'Permission denied. If you\'re on HTTP (not HTTPS), browsers block geolocation — try accessing the site via https:// or localhost.',
            2: 'Position unavailable. Your device could not determine its location right now.',
            3: 'Request timed out. Try again.',
        };
        alert(msgs[err.code] || 'Geolocation error: ' + err.message);
    });
}

// Add locate button as a Leaflet map control
const LocateControl = L.Control.extend({
    onAdd: function() {
        const btn = L.DomUtil.create('button', 'locate-btn');
        btn.id    = 'locateBtn';
        btn.title = 'Find the nearest doula to my current location';
        btn.innerHTML = '<i class="bi bi-geo-alt-fill"></i> Nearest doula';
        L.DomEvent.on(btn, 'click', function(e) {
            L.DomEvent.stopPropagation(e);
            findNearestDoula();
        });
        return btn;
    }
});
new LocateControl({ position: 'topleft' }).addTo(map);

// "Show all doulas" button — only visible when zoomed in past the overview
const ShowAllControl = L.Control.extend({
    onAdd: function() {
        const btn = L.DomUtil.create('button', 'locate-btn');
        btn.id    = 'showAllBtn';
        btn.title = 'Zoom out to see all doulas on the map';
        btn.innerHTML = '<i class="bi bi-arrows-angle-contract"></i> Show all doulas';
        btn.style.display = 'none';
        L.DomEvent.on(btn, 'click', function(e) {
            L.DomEvent.stopPropagation(e);
            map.closePopup();
            showAllDoulas(true);
        });
        L.DomEvent.disableClickPropagation(btn);
        return btn;
    }
});
new ShowAllControl({ position: 'topleft' }).addTo(map);

map.on('zoomend', () => {
    document.getElementById('showAllBtn').style.display =
        map.getZoom() > overviewZoom ? 'flex' : 'none';
});

// --- Invalidate map size on orientation change ------------------------
window.addEventListener('orientationchange', () => setTimeout(() => map.invalidateSize(), 200));

// --- Mobile view toggle -----------------------------------------------
function mobileView(view) {
    const listPanel = document.getElementById('listPanel');
    const mapPanel  = document.getElementById('mapPanel');
    const btnList   = document.getElementById('btnList');
    const btnMap    = document.getElementById('btnMap');

    if (view === 'map') {
        listPanel.style.display = 'none';
        mapPanel.style.display  = 'block';
        btnMap.classList.add('active');
        btnList.classList.remove('active');
        setTimeout(() => map.invalidateSize(), 50);
    } else {
        mapPanel.style.display  = '';
        listPanel.style.display = '';
        btnList.classList.add('active');
        btnMap.classList.remove('active');
    }
}
</script>
</body>
</html>
