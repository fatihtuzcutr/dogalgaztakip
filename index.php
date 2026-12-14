<?php
declare(strict_types=1);

$dataFile = __DIR__ . '/data.json';

$defaultSettings = [
    'duzeltme_katsayisi' => 1.03406,
    'kwh_carpani'        => 10.64,
    'kademe1_fiyat'      => 1.34745, // TL/kWh (KDV hariç)
    'kademe2_fiyat'      => 2.04060, // TL/kWh (KDV hariç)
    'kdv_orani'          => 20.0,    // %
    'kademe_siniri_m3'   => 200.0,   // Bilgilendirme / otomatik öneri sınırı
    'fatura_kesim_gunu'  => 4,       // Ayın kaçında fatura kesiliyor
];

function loadData(string $file, array $defaultSettings): array {
    if (!file_exists($file)) {
        return ['settings' => $defaultSettings, 'records' => []];
    }
    $raw = file_get_contents($file);
    $decoded = json_decode($raw ?: '', true);
    if (!is_array($decoded)) {
        return ['settings' => $defaultSettings, 'records' => []];
    }
    $decoded['settings'] = array_merge($defaultSettings, $decoded['settings'] ?? []);
    $decoded['records']  = $decoded['records'] ?? [];
    return $decoded;
}

function saveData(string $file, array $data): void {
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function trNum(float $val, int $decimals = 2): string {
    return number_format($val, $decimals, ',', '.');
}

function calculateBill(float $k1M3, float $k2M3, array $s): array {
    $totalM3 = $k1M3 + $k2M3;
    $k1Kwh   = round($k1M3 * $s['kwh_carpani'], 2);
    $k2Kwh   = round($k2M3 * $s['kwh_carpani'], 2);
    $totalKwh = $k1Kwh + $k2Kwh;

    $k1Tutar = round($k1Kwh * $s['kademe1_fiyat'], 2);
    $k2Tutar = round($k2Kwh * $s['kademe2_fiyat'], 2);
    $faturaTutari = round($k1Tutar + $k2Tutar, 2);
    $kdv = round($faturaTutari * ($s['kdv_orani'] / 100), 2);
    $toplamTutar = round($faturaTutari + $kdv, 2);

    return [
        'total_m3'      => $totalM3,
        'k1_m3'         => $k1M3,
        'k2_m3'         => $k2M3,
        'total_kwh'     => $totalKwh,
        'k1_kwh'        => $k1Kwh,
        'k2_kwh'        => $k2Kwh,
        'k1_tutar'      => $k1Tutar,
        'k2_tutar'      => $k2Tutar,
        'fatura_tutari' => $faturaTutari,
        'kdv'           => $kdv,
        'toplam_tutar'  => $toplamTutar,
    ];
}

$data = loadData($dataFile, $defaultSettings);
$settings = $data['settings'];
$records  = $data['records'];

$result = null;
$error  = null;

$ilkEndeks = '';
$sonEndeks = '';
$kademe2M3 = '0';
$notText   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'calculate';

    if ($action === 'save_settings') {
        $settings['duzeltme_katsayisi'] = max(0.00001, (float)str_replace(',', '.', $_POST['duzeltme_katsayisi'] ?? '1.03406'));
        $settings['kwh_carpani']        = max(0.1, (float)str_replace(',', '.', $_POST['kwh_carpani'] ?? '10.64'));
        $settings['kademe1_fiyat']      = max(0.0, (float)str_replace(',', '.', $_POST['kademe1_fiyat'] ?? '1.34745'));
        $settings['kademe2_fiyat']      = max(0.0, (float)str_replace(',', '.', $_POST['kademe2_fiyat'] ?? '2.04060'));
        $settings['kdv_orani']          = max(0.0, (float)str_replace(',', '.', $_POST['kdv_orani'] ?? '20'));
        $settings['kademe_siniri_m3']   = max(0.0, (float)str_replace(',', '.', $_POST['kademe_siniri_m3'] ?? '200'));
        $settings['fatura_kesim_gunu']  = max(1, min(31, (int)($_POST['fatura_kesim_gunu'] ?? 4)));
        $data['settings'] = $settings;
        saveData($dataFile, $data);
        header('Location: ' . $_SERVER['PHP_SELF'] . '?saved=settings');
        exit;
    }

    if ($action === 'delete_record') {
        $id = $_POST['id'] ?? '';
        $data['records'] = array_values(array_filter($records, fn($r) => ($r['id'] ?? '') !== $id));
        saveData($dataFile, $data);
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }

    if ($action === 'calculate' || $action === 'save_record') {
        $ilkEndeks = str_replace(',', '.', trim($_POST['ilk_endeks'] ?? ''));
        $sonEndeks = str_replace(',', '.', trim($_POST['son_endeks'] ?? ''));
        $notText   = trim($_POST['not'] ?? '');

        if ($ilkEndeks === '' || $sonEndeks === '') {
            $error = 'Lütfen İlk Endeks ve Son Endeks değerlerini girin.';
        } else {
            $ilk = (float)$ilkEndeks;
            $son = (float)$sonEndeks;

            if ($son < $ilk) {
                $error = 'Son Endeks, İlk Endeks değerinden küçük olamaz.';
            } else {
                $totalM3 = round($son - $ilk, 3);
                $sinir   = (float)$settings['kademe_siniri_m3'];
                if ($totalM3 > $sinir) {
                    $k1 = $sinir;
                    $k2 = round($totalM3 - $sinir, 3);
                } else {
                    $k1 = $totalM3;
                    $k2 = 0.0;
                }
                $result = calculateBill($k1, $k2, $settings);

                if ($action === 'save_record') {
                    array_unshift($data['records'], [
                        'id'          => uniqid('rec_', true),
                        'date'        => date('Y-m-d H:i'),
                        'ilk_endeks'  => $ilk,
                        'son_endeks'  => $son,
                        'not'         => $notText,
                        'calc'        => $result,
                    ]);
                    saveData($dataFile, $data);
                    $records = $data['records'];
                }
            }
        }
    }
}

$lastIlkEndeks = !empty($records) ? (string)$records[0]['ilk_endeks'] : '';
$totalSpent = array_reduce($records, fn($carry, $r) => $carry + ($r['calc']['toplam_tutar'] ?? 0), 0.0);
$totalM3All = array_reduce($records, fn($carry, $r) => $carry + ($r['calc']['total_m3'] ?? 0), 0.0);

// Fatura dönemi ve günlük ortalama hesabı
$kesimGunu = max(1, min(31, (int)$settings['fatura_kesim_gunu']));
$today = new DateTimeImmutable('today');
$currentDay = (int)$today->format('j');
if ($currentDay >= $kesimGunu) {
    $periodStart = new DateTimeImmutable($today->format('Y-m-') . str_pad((string)min($kesimGunu, (int)$today->format('t')), 2, '0', STR_PAD_LEFT));
    $nextMonth   = $today->modify('first day of next month');
    $periodEnd   = new DateTimeImmutable($nextMonth->format('Y-m-') . str_pad((string)min($kesimGunu, (int)$nextMonth->format('t')), 2, '0', STR_PAD_LEFT));
} else {
    $prevMonth   = $today->modify('first day of last month');
    $periodStart = new DateTimeImmutable($prevMonth->format('Y-m-') . str_pad((string)min($kesimGunu, (int)$prevMonth->format('t')), 2, '0', STR_PAD_LEFT));
    $periodEnd   = new DateTimeImmutable($today->format('Y-m-') . str_pad((string)min($kesimGunu, (int)$today->format('t')), 2, '0', STR_PAD_LEFT));
}
$totalPeriodDays = max(1, (int)$periodStart->diff($periodEnd)->days);
$elapsedDays     = max(1, (int)$periodStart->diff($today)->days);
$allowedDailyAvg = (float)$settings['kademe_siniri_m3'] / $totalPeriodDays;
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0b5ed7">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="Doğal Gaz">
    <link rel="manifest" href="manifest.json">
    <title>Doğal Gaz Tüketim Takip</title>
    <style>
        :root {
            --primary: #0b5ed7;
            --primary-dark: #084298;
            --bg: #f1f5f9;
            --card: #ffffff;
            --text: #1e293b;
            --muted: #64748b;
            --border: #e2e8f0;
            --danger: #dc2626;
            --success: #16a34a;
            --warn-bg: #fef9c3;
            --warn-border: #fde047;
        }
        * { box-sizing: border-box; }
        html, body {
            overflow-x: hidden;
            max-width: 100%;
        }
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.5;
        }
        header {
            background: var(--primary);
            color: #fff;
            padding: 14px 20px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        header h1 {
            margin: 0;
            font-size: 1.15rem;
            font-weight: 600;
        }
        .icon-btn {
            background: rgba(255,255,255,0.18);
            color: #fff;
            border: none;
            border-radius: 8px;
            padding: 7px 11px;
            font-size: 1.1rem;
            cursor: pointer;
            line-height: 1;
            flex-shrink: 0;
        }
        .icon-btn:hover { background: rgba(255,255,255,0.28); }
        .modal-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.55);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .modal-backdrop.open { display: flex; }
        .modal-box {
            background: #fff;
            border-radius: 14px;
            width: 100%;
            max-width: 540px;
            max-height: 90vh;
            overflow-y: auto;
            padding: 20px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        .container {
            max-width: 1080px;
            margin: 24px auto;
            padding: 0 16px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        @media (max-width: 820px) {
            .container { grid-template-columns: 1fr; }
        }
        @media (max-width: 600px) {
            .container { margin: 12px auto; padding: 0 10px; gap: 14px; }
            .card { padding: 14px; }
            .card-title { flex-wrap: wrap; gap: 8px; }
            .btn-row { flex-direction: column; }
            .desktop-table { display: none; }
            .mobile-history { display: flex; flex-direction: column; gap: 10px; }
        }
        @media (min-width: 601px) {
            .mobile-history { display: none; }
        }
        .swipe-item {
            position: relative;
            overflow: hidden;
            border-radius: 10px;
            border: 1px solid var(--border);
            background: var(--danger);
        }
        .swipe-bg {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            padding-right: 20px;
            color: #fff;
            font-weight: 700;
            font-size: 0.9rem;
        }
        .swipe-content {
            position: relative;
            background: #fff;
            padding: 12px;
            transition: transform 0.2s ease;
            touch-action: pan-y;
        }
        .swipe-row-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-weight: 600;
            margin-bottom: 4px;
        }
        .swipe-row-sub {
            font-size: 0.82rem;
            color: var(--muted);
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 6px;
        }
        .card {
            min-width: 0;
            background: var(--card);
            border-radius: 14px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.05);
            border: 1px solid var(--border);
        }
        .card-title {
            margin: 0 0 16px 0;
            font-size: 1.05rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid var(--border);
            padding-bottom: 10px;
        }
        .form-group { margin-bottom: 14px; }
        .index-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        label {
            display: block;
            font-size: 0.875rem;
            font-weight: 500;
            margin-bottom: 5px;
            color: var(--text);
        }
        input[type="number"], input[type="text"] {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 0.95rem;
            transition: border-color .15s;
        }
        input:focus {
            outline: none;
            border-color: var(--primary);
        }
        .hint {
            font-size: 0.78rem;
            color: var(--muted);
            margin-top: 4px;
        }
        .btn-row {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 16px;
        }
        button, .btn {
            cursor: pointer;
            border: none;
            border-radius: 8px;
            padding: 10px 16px;
            font-size: 0.92rem;
            font-weight: 600;
            transition: background .15s, opacity .15s;
        }
        .btn-primary { background: var(--primary); color: #fff; flex: 1; }
        .btn-primary:hover { background: var(--primary-dark); }
        .btn-success { background: var(--success); color: #fff; flex: 1; }
        .btn-success:hover { opacity: 0.9; }
        .btn-outline {
            background: transparent;
            border: 1px solid var(--border);
            color: var(--text);
            font-size: 0.8rem;
            padding: 5px 10px;
        }
        .btn-danger {
            background: #fee2e2;
            color: var(--danger);
            padding: 5px 10px;
            font-size: 0.8rem;
        }
        .alert {
            padding: 10px 14px;
            border-radius: 8px;
            font-size: 0.88rem;
            margin-bottom: 14px;
        }
        .alert-error { background: #fee2e2; color: #991b1b; }
        .alert-warn { background: var(--warn-bg); border: 1px solid var(--warn-border); color: #854d0e; }
        .detail-row {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            font-size: 0.92rem;
            border-bottom: 1px dashed #f1f5f9;
        }
        .detail-row .lbl { color: var(--muted); }
        .detail-row .val { font-weight: 600; }
        .total-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 14px;
            padding-top: 14px;
            border-top: 2px dashed var(--border);
            font-size: 1.15rem;
            font-weight: 700;
        }
        .total-row .val { color: var(--danger); font-size: 1.3rem; }
        .full-width { grid-column: 1 / -1; }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.88rem;
        }
        th, td {
            text-align: left;
            padding: 10px 8px;
            border-bottom: 1px solid var(--border);
        }
        th { color: var(--muted); font-weight: 600; }
        .stats-bar {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 12px;
            font-size: 0.88rem;
            color: var(--muted);
        }
        .stats-bar strong { color: var(--text); }
        details summary {
            cursor: pointer;
            font-weight: 600;
            font-size: 0.92rem;
            color: var(--primary);
        }
        .settings-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
            margin-top: 12px;
        }
    </style>
</head>
<body>

<header>
    <h1>🔥 Doğal Gaz Tüketim Takip</h1>
    <div style="display:flex; gap:8px; align-items:center;">
        <button type="button" id="installBtn" class="icon-btn" hidden title="Uygulamayı Yükle">📲</button>
        <button type="button" class="icon-btn" onclick="openSettingsModal()" title="Tarife &amp; Birim Fiyat Ayarları">⚙️</button>
    </div>
</header>

<div class="container">
    <!-- Sol: Hesaplama Formu -->
    <div class="card">
        <div class="card-title">
            <span>Sayaç Endeksi Girişi</span>
            <?php if ($lastIlkEndeks !== ''): ?>
                <button type="button" class="btn-outline" onclick="document.getElementById('ilk_endeks').value='<?= htmlspecialchars($lastIlkEndeks) ?>'; updatePreview();">
                    İlk Endeksi Aktar (<?= htmlspecialchars($lastIlkEndeks) ?>)
                </button>
            <?php endif; ?>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="post">
            <div class="index-row">
                <div class="form-group">
                    <label for="ilk_endeks">İlk Endeks (m³)</label>
                    <input type="number" step="0.001" id="ilk_endeks" name="ilk_endeks" required
                           value="<?= htmlspecialchars($ilkEndeks) ?>" placeholder="1250.5" oninput="updatePreview()">
                </div>

                <div class="form-group">
                    <label for="son_endeks">Son Endeks (m³)</label>
                    <input type="number" step="0.001" id="son_endeks" name="son_endeks" required
                           value="<?= htmlspecialchars($sonEndeks) ?>" placeholder="1307.9" oninput="updatePreview()">
                </div>
            </div>

            <div id="live_tuketim_box" class="alert alert-warn" style="display:none;">
                Toplam Tüketim: <strong id="live_total_m3">0</strong> m³
                <span id="live_limit_msg"></span>
            </div>

            <div class="form-group">
                <label for="not">Not (İsteğe Bağlı)</label>
                <input type="text" id="not" name="not" value="<?= htmlspecialchars($notText) ?>" placeholder="Örn: Aralık 2026 Faturası">
            </div>

            <div class="btn-row">
                <button type="submit" name="action" value="calculate" class="btn-primary">Hesapla</button>
                <button type="submit" name="action" value="save_record" class="btn-success">Hesapla &amp; Kaydet</button>
            </div>
        </form>
    </div>

    <!-- Sağ: Fatura Hesaplama Detayları -->
    <div class="card">
        <div class="card-title">
            <span>Fatura Hesaplama Detayları</span>
        </div>

        <?php if ($result): ?>
            <div class="detail-row">
                <span class="lbl">Fatura Tutarı (KDV Hariç)</span>
                <span class="val">₺<?= trNum($result['fatura_tutari']) ?></span>
            </div>
            <div class="detail-row">
                <span class="lbl">KDV (%<?= trNum($settings['kdv_orani'], 0) ?>)</span>
                <span class="val">₺<?= trNum($result['kdv']) ?></span>
            </div>
            <div class="detail-row">
                <span class="lbl">Düzeltme Katsayısı</span>
                <span class="val"><?= number_format($settings['duzeltme_katsayisi'], 5, '.', '') ?></span>
            </div>
            <div class="detail-row">
                <span class="lbl">Tüketim Miktarı (Sm³)</span>
                <span class="val"><?= trNum($result['total_m3'], 2) ?> m³</span>
            </div>
            <div class="detail-row">
                <span class="lbl">Tüketim Enerji Miktarı (kWh)</span>
                <span class="val"><?= trNum($result['total_kwh'], 2) ?> kWh</span>
            </div>
            <div class="detail-row">
                <span class="lbl">Kademe 1 Tüketim (kWh)</span>
                <span class="val"><?= trNum($result['k1_kwh'], 2) ?></span>
            </div>
            <div class="detail-row">
                <span class="lbl">Kademe 1 Tüketim Tutarı</span>
                <span class="val">₺<?= trNum($result['k1_tutar']) ?></span>
            </div>
            <div class="detail-row">
                <span class="lbl">Kademe 2 Tüketim (kWh)</span>
                <span class="val"><?= trNum($result['k2_kwh'], 2) ?></span>
            </div>
            <div class="detail-row">
                <span class="lbl">Kademe 2 Tüketim Tutarı</span>
                <span class="val">₺<?= trNum($result['k2_tutar']) ?></span>
            </div>

            <div class="total-row">
                <span>Toplam Tutar</span>
                <span class="val">₺<?= trNum($result['toplam_tutar']) ?></span>
            </div>

            <?php
                $dailyAvg = $result['total_m3'] / $elapsedDays;
                $projectedM3 = $dailyAvg * $totalPeriodDays;
                $isOverDaily = $dailyAvg > $allowedDailyAvg;
            ?>
            <div class="alert <?= $isOverDaily ? 'alert-error' : 'alert-warn' ?>" style="margin-top:14px; margin-bottom:0;">
                <strong>Günlük Ortalama: <?= trNum($dailyAvg, 2) ?> m³/gün</strong>
                (Sınır: <?= trNum($allowedDailyAvg, 2) ?> m³/gün)
                — <?= $isOverDaily ? '<strong>Günlük sınırın ÜSTÜNDE!</strong>' : 'Günlük sınırın altında.' ?>
                <div style="font-size:0.82rem; margin-top:4px;">
                    Dönem: <?= $periodStart->format('d.m.Y') ?> - <?= $periodEnd->format('d.m.Y') ?> (<?= $elapsedDays ?>. gün / <?= $totalPeriodDays ?> gün)
                    • Dönem sonu tahmini: <strong><?= trNum($projectedM3, 1) ?> m³</strong>
                </div>
            </div>
        <?php else: ?>
            <p style="color: var(--muted); font-size: 0.92rem;">
                Soldaki formdan <strong>İlk Endeks</strong> ve <strong>Son Endeks</strong> değerlerini girip <strong>Hesapla</strong> butonuna basın.
            </p>
        <?php endif; ?>
    </div>

    <!-- Alt: Kayıtlı Tüketim Geçmişi -->
    <div class="card full-width">
        <div class="card-title">
            <span>Tüketim Geçmişi</span>
            <div class="stats-bar" style="margin:0;">
                <span>Toplam Tüketim: <strong><?= trNum($totalM3All, 2) ?> m³</strong></span>
                <span>Toplam Ödenen: <strong>₺<?= trNum($totalSpent) ?></strong></span>
            </div>
        </div>

        <?php if (empty($records)): ?>
            <p style="color: var(--muted); font-size: 0.9rem;">Henüz kaydedilmiş bir okuma yok.</p>
        <?php else: ?>
            <div class="desktop-table" style="overflow-x:auto;">
                <table>
                    <thead>
                        <tr>
                            <th>Tarih</th>
                            <th>İlk Endeks</th>
                            <th>Son Endeks</th>
                            <th>Tüketim (m³)</th>
                            <th>1. Kademe</th>
                            <th>2. Kademe</th>
                            <th>Toplam Tutar</th>
                            <th>Not</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($records as $rec): $c = $rec['calc']; ?>
                            <tr>
                                <td><?= htmlspecialchars($rec['date']) ?></td>
                                <td><?= trNum((float)$rec['ilk_endeks'], 2) ?></td>
                                <td><?= trNum((float)$rec['son_endeks'], 2) ?></td>
                                <td><strong><?= trNum((float)$c['total_m3'], 2) ?> m³</strong></td>
                                <td><?= trNum((float)$c['k1_m3'], 2) ?> m³</td>
                                <td><?= trNum((float)$c['k2_m3'], 2) ?> m³</td>
                                <td><strong>₺<?= trNum((float)$c['toplam_tutar']) ?></strong></td>
                                <td><?= htmlspecialchars($rec['not'] ?? '') ?></td>
                                <td>
                                    <form method="post" style="margin:0;" onsubmit="return confirm('Bu kaydı silmek istediğinize emin misiniz?');">
                                        <input type="hidden" name="action" value="delete_record">
                                        <input type="hidden" name="id" value="<?= htmlspecialchars($rec['id']) ?>">
                                        <button type="submit" class="btn-danger">Sil</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="mobile-history">
                <?php foreach ($records as $rec): $c = $rec['calc']; ?>
                    <div class="swipe-item" data-id="<?= htmlspecialchars($rec['id']) ?>">
                        <div class="swipe-bg">🗑️ Sil</div>
                        <div class="swipe-content">
                            <div class="swipe-row-top">
                                <span><?= trNum((float)$c['total_m3'], 2) ?> m³</span>
                                <span style="color:var(--danger);">₺<?= trNum((float)$c['toplam_tutar']) ?></span>
                            </div>
                            <div class="swipe-row-sub">
                                <span><?= htmlspecialchars($rec['date']) ?></span>
                                <span><?= trNum((float)$rec['ilk_endeks'], 2) ?> → <?= trNum((float)$rec['son_endeks'], 2) ?></span>
                            </div>
                            <?php if (!empty($rec['not'])): ?>
                                <div style="font-size:0.8rem; color:var(--text); margin-top:4px;"><?= htmlspecialchars($rec['not']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <div style="font-size:0.75rem; color:var(--muted); text-align:center;">Silmek için kaydı sola sürükleyin</div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Tarife Ayarları Modal -->
    <div id="settingsModal" class="modal-backdrop" onclick="if(event.target===this) closeSettingsModal()">
        <div class="modal-box">
            <div class="card-title">
                <span>⚙️ Tarife &amp; Birim Fiyat Ayarları</span>
                <button type="button" class="btn-outline" onclick="closeSettingsModal()">✕</button>
            </div>
            <form method="post">
                <input type="hidden" name="action" value="save_settings">
                <div class="settings-grid">
                    <div class="form-group">
                        <label>Düzeltme Katsayısı</label>
                        <input type="number" step="0.00001" name="duzeltme_katsayisi" value="<?= htmlspecialchars((string)$settings['duzeltme_katsayisi']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Enerji Çarpanı (kWh / m³)</label>
                        <input type="number" step="0.01" name="kwh_carpani" value="<?= htmlspecialchars((string)$settings['kwh_carpani']) ?>">
                    </div>
                    <div class="form-group">
                        <label>1. Kademe Fiyat (₺/kWh)</label>
                        <input type="number" step="0.00001" name="kademe1_fiyat" value="<?= htmlspecialchars((string)$settings['kademe1_fiyat']) ?>">
                    </div>
                    <div class="form-group">
                        <label>2. Kademe Fiyat (₺/kWh)</label>
                        <input type="number" step="0.00001" name="kademe2_fiyat" value="<?= htmlspecialchars((string)$settings['kademe2_fiyat']) ?>">
                    </div>
                    <div class="form-group">
                        <label>KDV Oranı (%)</label>
                        <input type="number" step="0.1" name="kdv_orani" value="<?= htmlspecialchars((string)$settings['kdv_orani']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Kademe Sınırı (m³)</label>
                        <input type="number" step="1" name="kademe_siniri_m3" value="<?= htmlspecialchars((string)$settings['kademe_siniri_m3']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Fatura Kesim Günü (Ayın Kaçı)</label>
                        <input type="number" min="1" max="31" step="1" name="fatura_kesim_gunu" value="<?= htmlspecialchars((string)$settings['fatura_kesim_gunu']) ?>">
                    </div>
                </div>
                <div class="btn-row">
                    <button type="submit" class="btn-primary">Ayarları Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openSettingsModal() {
    document.getElementById('settingsModal').classList.add('open');
}
function closeSettingsModal() {
    document.getElementById('settingsModal').classList.remove('open');
}
const kademeSiniri = <?= json_encode((float)$settings['kademe_siniri_m3']) ?>;
function updatePreview() {
    const ilk = parseFloat(document.getElementById('ilk_endeks').value);
    const son = parseFloat(document.getElementById('son_endeks').value);
    const box = document.getElementById('live_tuketim_box');
    const totalEl = document.getElementById('live_total_m3');
    const msgEl = document.getElementById('live_limit_msg');

    if (!isNaN(ilk) && !isNaN(son) && son >= ilk) {
        const diff = son - ilk;
        totalEl.textContent = diff.toFixed(2);
        if (diff > kademeSiniri) {
            const asim = (diff - kademeSiniri).toFixed(2);
            msgEl.textContent = ` (${kademeSiniri} m³ sınırı aşıldı, ${asim} m³ 2. kademeden hesaplanacak)`;
        } else {
            msgEl.textContent = '';
        }
        box.style.display = 'block';
    } else {
        box.style.display = 'none';
    }
}
updatePreview();
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('sw.js').catch(() => {});
}

let deferredPrompt;
const installBtn = document.getElementById('installBtn');
window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredPrompt = e;
    if (installBtn) installBtn.hidden = false;
});
if (installBtn) {
    installBtn.addEventListener('click', async () => {
        if (!deferredPrompt) return;
        deferredPrompt.prompt();
        await deferredPrompt.userChoice;
        deferredPrompt = null;
        installBtn.hidden = true;
    });
}
window.addEventListener('appinstalled', () => {
    if (installBtn) installBtn.hidden = true;
});

// Mobilde sola sürükleyerek silme
document.querySelectorAll('.swipe-item').forEach((item) => {
    const content = item.querySelector('.swipe-content');
    let startX = 0, currentX = 0, dragging = false;

    content.addEventListener('touchstart', (e) => {
        startX = e.touches[0].clientX;
        currentX = 0;
        dragging = true;
        content.style.transition = 'none';
    }, { passive: true });

    content.addEventListener('touchmove', (e) => {
        if (!dragging) return;
        const dx = e.touches[0].clientX - startX;
        if (dx < 0) {
            currentX = Math.max(dx, -140);
            content.style.transform = `translateX(${currentX}px)`;
        }
    }, { passive: true });

    content.addEventListener('touchend', async () => {
        if (!dragging) return;
        dragging = false;
        content.style.transition = 'transform 0.2s ease';

        if (currentX < -90) {
            content.style.transform = 'translateX(-100%)';
            const id = item.dataset.id;
            const body = new URLSearchParams({ action: 'delete_record', id });
            await fetch(window.location.href, { method: 'POST', body });
            item.remove();
        } else {
            content.style.transform = 'translateX(0)';
        }
    });
});
</script>

</body>
</html>
