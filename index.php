<?php
// Sabit Ayarlar
define('TOPLAM_KAPASITE', 120);
define('VERI_DOSYASI', __DIR__ . '/veriler.json');

// Verileri JSON dosyasından oku (dosya yoksa boş başlat)
function verileriYukle() {
    if (!file_exists(VERI_DOSYASI)) {
        return ['araclar' => [], 'gunluk_ciro' => 0];
    }
    $icerik = file_get_contents(VERI_DOSYASI);
    $veri = json_decode($icerik, true);
    if (!is_array($veri)) {
        return ['araclar' => [], 'gunluk_ciro' => 0];
    }
    return $veri;
}

// Verileri JSON dosyasına kaydet
function verileriKaydet($veri) {
    file_put_contents(VERI_DOSYASI, json_encode($veri, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

// "SS:DD" formatındaki saati toplam dakikaya çeviren yardımcı fonksiyon
// Örn: "09:40" -> 9 * 60 + 40 = 580 dakika
function saatiDakikayaCevir($saatStr) {
    $parcalar = explode(':', $saatStr);
    $saat = (int)$parcalar[0];
    $dakika = (int)$parcalar[1];
    return $saat * 60 + $dakika;
}

// Dakika bazlı gündüz ve gece ücret hesaplama fonksiyonu
function ucretHesapla($girisStr, $cikisStr) {
    $baslangic = saatiDakikayaCevir($girisStr);
    $bitis = saatiDakikayaCevir($cikisStr);

    // Eğer çıkış saati giriş saatinden küçükse ertesi güne sarkmış demektir
    if ($bitis < $baslangic) {
        $bitis += 24 * 60; // 1440 dakika ekle
    }

    $toplamDakika = $bitis - $baslangic;

    // 1. Kural: İlk 15 dakika ücretsiz
    if ($toplamDakika <= 15) {
        return [
            'toplamDakika' => $toplamDakika,
            'gunduzDakika' => 0,
            'geceDakika' => 0,
            'gunduzSaat' => 0,
            'geceSaat' => 0,
            'gunduzUcret' => 0,
            'geceUcret' => 0,
            'toplamUcret' => 0,
            'ucretsizMi' => true
        ];
    }

    // Her bir dakikayı tek tek kontrol edip gündüz mü gece mi olduğunu say
    // Gündüz: 08:00 (480. dk) - 22:00 (1320. dk)
    // Gece:   22:00 (1320. dk) - 08:00 (480. dk)
    $gunduzDakika = 0;
    $geceDakika = 0;

    for ($dk = $baslangic; $dk < $bitis; $dk++) {
        $gunIciDakika = $dk % 1440;
        if ($gunIciDakika >= 480 && $gunIciDakika < 1320) {
            $gunduzDakika++;
        } else {
            $geceDakika++;
        }
    }

    // Gündüz: İlk 1 saat 60 TL, sonraki her saat 40 TL
    $gunduzSaat = (int)ceil($gunduzDakika / 60);
    $gunduzUcret = 0;
    if ($gunduzSaat >= 1) {
        $gunduzUcret = 60 + ($gunduzSaat - 1) * 40;
    }

    // Gece: 22:00 - 08:00 arası saat başı 25 TL
    $geceSaat = (int)ceil($geceDakika / 60);
    $geceUcret = $geceSaat * 25;

    return [
        'toplamDakika' => $toplamDakika,
        'gunduzDakika' => $gunduzDakika,
        'geceDakika' => $geceDakika,
        'gunduzSaat' => $gunduzSaat,
        'geceSaat' => $geceSaat,
        'gunduzUcret' => $gunduzUcret,
        'geceUcret' => $geceUcret,
        'toplamUcret' => $gunduzUcret + $geceUcret,
        'ucretsizMi' => false
    ];
}

// Başlangıç verilerini yükle
$veri = verileriYukle();
$mesaj = '';
$fis = null;

// Form İşlemleri (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $islem = $_POST['islem'] ?? '';

    // 1) Yeni Araç Girişi
    if ($islem === 'giris') {
        $plaka = mb_strtoupper(trim($_POST['plaka'] ?? ''), 'UTF-8');
        $girisSaati = trim($_POST['giris_saati'] ?? '');

        if (count($veri['araclar']) >= TOPLAM_KAPASITE) {
            $mesaj = 'Otopark tamamen dolu! Yeni araç alınamaz.';
        } elseif ($plaka === '' || $girisSaati === '') {
            $mesaj = 'Lütfen plaka ve giriş saatini eksiksiz girin.';
        } else {
            // Aynı plaka zaten içeride mi kontrol et
            $varMi = false;
            foreach ($veri['araclar'] as $arac) {
                if ($arac['plaka'] === $plaka) {
                    $varMi = true;
                    break;
                }
            }

            if ($varMi) {
                $mesaj = 'Bu plaka zaten otoparkta kayıtlı!';
            } else {
                $veri['araclar'][] = [
                    'plaka' => $plaka,
                    'giris_saati' => $girisSaati
                ];
                verileriKaydet($veri);
            }
        }
    }

    // 2) Araç Çıkışı ve Ücret Hesaplama
    if ($islem === 'cikis') {
        $index = isset($_POST['index']) ? (int)$_POST['index'] : -1;
        $cikisSaati = trim($_POST['cikis_saati'] ?? '');

        if (isset($veri['araclar'][$index]) && strpos($cikisSaati, ':') !== false) {
            $arac = $veri['araclar'][$index];
            $sonuc = ucretHesapla($arac['giris_saati'], $cikisSaati);

            $veri['gunluk_ciro'] += $sonuc['toplamUcret'];
            array_splice($veri['araclar'], $index, 1);
            verileriKaydet($veri);

            $fis = [
                'plaka' => $arac['plaka'],
                'giris' => $arac['giris_saati'],
                'cikis' => $cikisSaati,
                'sonuc' => $sonuc
            ];
        }
    }

    // 3) Örnek Test (16 BUR 123: 09:40 -> 12:10 = 140 TL)
    if ($islem === 'ornek_test') {
        $fis = [
            'plaka' => '16 BUR 123 (Örnek Test)',
            'giris' => '09:40',
            'cikis' => '12:10',
            'sonuc' => ucretHesapla('09:40', '12:10')
        ];
    }
}

// Güncel Doluluk Hesapları
$doluYer = count($veri['araclar']);
$bosYer = TOPLAM_KAPASITE - $doluYer;
$gunlukCiro = $veri['gunluk_ciro'];
$suAnkiSaat = date('H:i');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Yeşil Bursa Otoparkı - PHP Otomasyon</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

    <header class="ust-bilgi">
        <div class="konteyner">
            <h1>Yeşil Bursa Otoparkı</h1>
            <p>Otopark Sorumlusu: Serkan Aksoy | Şehir Merkezi Şubesi</p>
        </div>
    </header>

    <main class="konteyner">
        <?php if ($mesaj !== ''): ?>
            <div class="uyari-kutusu"><?php echo htmlspecialchars($mesaj); ?></div>
        <?php endif; ?>

        <!-- Doluluk ve Özet Bilgileri -->
        <section class="istatistikler">
            <div class="kart">
                <h3>Toplam Kapasite</h3>
                <p class="sayi"><?php echo TOPLAM_KAPASITE; ?></p>
            </div>
            <div class="kart yesil">
                <h3>Boş Yer</h3>
                <p class="sayi"><?php echo $bosYer; ?></p>
            </div>
            <div class="kart turuncu">
                <h3>İçerideki Araç</h3>
                <p class="sayi"><?php echo $doluYer; ?></p>
            </div>
            <div class="kart mavi">
                <h3>Günlük Kasa</h3>
                <p class="sayi"><?php echo $gunlukCiro; ?> TL</p>
            </div>
        </section>

        <div class="iki-sutun">
            <!-- Sol Sütun: Araç Giriş Formu -->
            <section class="panel">
                <h2>Araç Girişi</h2>
                <form method="POST" action="index.php">
                    <input type="hidden" name="islem" value="giris">
                    <div class="form-grup">
                        <label for="plakaInput">Araç Plakası</label>
                        <input type="text" id="plakaInput" name="plaka" placeholder="Örn: 16 BUR 123" required>
                    </div>
                    <div class="form-grup">
                        <label for="girisSaatiInput">Giriş Saati (SS:DD)</label>
                        <input type="time" id="girisSaatiInput" name="giris_saati" value="<?php echo $suAnkiSaat; ?>" required>
                    </div>
                    <button type="submit" class="btn btn-ana">Giriş Kaydet</button>
                </form>

                <hr>

                <!-- Hızlı Test ve Tarife Bilgisi -->
                <h3>Ücret Tarifesi</h3>
                <ul class="tarife-listesi">
                    <li><strong>0 – 15 dk:</strong> Ücretsiz</li>
                    <li><strong>15 dk – 1 saat (Gündüz):</strong> 60 TL</li>
                    <li><strong>Sonraki her saat (Gündüz):</strong> +40 TL</li>
                    <li><strong>Gece (22:00 – 08:00) saat başı:</strong> 25 TL</li>
                </ul>
                <form method="POST" action="index.php">
                    <input type="hidden" name="islem" value="ornek_test">
                    <button type="submit" class="btn btn-ikincil">
                        Örnek Hesabı Dene (16 BUR 123)
                    </button>
                </form>
            </section>

            <!-- Sağ Sütun: İçerideki Araçlar Listesi -->
            <section class="panel">
                <h2>İçerideki Araçlar</h2>
                <?php if ($doluYer === 0): ?>
                    <p class="bos-mesaj">Şu an otoparkta araç bulunmuyor.</p>
                <?php else: ?>
                    <div class="tablo-kapsayici">
                        <table>
                            <thead>
                                <tr>
                                    <th>Plaka</th>
                                    <th>Giriş Saati</th>
                                    <th>Çıkış Saati & İşlem</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($veri['araclar'] as $index => $arac): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($arac['plaka']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($arac['giris_saati']); ?></td>
                                        <td>
                                            <form method="POST" action="index.php" class="cikis-form">
                                                <input type="hidden" name="islem" value="cikis">
                                                <input type="hidden" name="index" value="<?php echo $index; ?>">
                                                <input type="time" name="cikis_saati" value="<?php echo $suAnkiSaat; ?>" required>
                                                <button type="submit" class="btn btn-cikis">Çıkış Yap</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </div>

        <!-- Fiş / Ücret Dökümü Alanı (Araç çıkışı veya test yapıldığında görünür) -->
        <?php if ($fis !== null): ?>
            <?php $sonuc = $fis['sonuc']; ?>
            <section id="fisPaneli" class="panel fis-kutusu">
                <div class="fis-baslik">
                    <h2>Ödeme Fişi ve Hesap Dökümü</h2>
                    <a href="index.php" class="btn btn-kucuk" style="text-decoration:none;">Kapat</a>
                </div>
                <div class="fis-satir"><span>Plaka</span><span><strong><?php echo htmlspecialchars($fis['plaka']); ?></strong></span></div>
                <div class="fis-satir"><span>Giriş Saati</span><span><?php echo htmlspecialchars($fis['giris']); ?></span></div>
                <div class="fis-satir"><span>Çıkış Saati</span><span><?php echo htmlspecialchars($fis['cikis']); ?></span></div>
                <div class="fis-satir"><span>Toplam Kalış</span><span><?php echo $sonuc['toplamDakika']; ?> dakika</span></div>

                <?php if ($sonuc['ucretsizMi']): ?>
                    <div class="fis-satir">
                        <span>Durum</span>
                        <span><strong>İlk 15 dakika ücretsiz</strong></span>
                    </div>
                <?php else: ?>
                    <?php if ($sonuc['gunduzSaat'] > 0): ?>
                        <div class="fis-satir">
                            <span>Gündüz Süresi (<?php echo $sonuc['gunduzDakika']; ?> dk → <?php echo $sonuc['gunduzSaat']; ?> saat)</span>
                            <span><?php echo $sonuc['gunduzUcret']; ?> TL</span>
                        </div>
                    <?php endif; ?>
                    <?php if ($sonuc['geceSaat'] > 0): ?>
                        <div class="fis-satir">
                            <span>Gece Süresi (<?php echo $sonuc['geceDakika']; ?> dk → <?php echo $sonuc['geceSaat']; ?> saat × 25 TL)</span>
                            <span><?php echo $sonuc['geceUcret']; ?> TL</span>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <div class="fis-toplam">
                    <span>ÖDENECEK TUTAR</span>
                    <span><?php echo $sonuc['toplamUcret']; ?> TL</span>
                </div>
                <button type="button" onclick="window.print()" class="btn btn-ana yazdir-btn">Fişi Yazdır</button>
            </section>
        <?php endif; ?>
    </main>

</body>
</html>
