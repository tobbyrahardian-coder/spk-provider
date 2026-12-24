<?php
require_once __DIR__.'/config/bootstrap.php';
requireLogin();
require_once __DIR__.'/config/excel_sync.php';
$page = $_GET['page'] ?? 'dashboard';
$allowed = ['dashboard','providers','criteria','matrix','calculation','ranking'];
if (!in_array($page,$allowed,true)) $page='dashboard';

if ($_SERVER['REQUEST_METHOD']==='POST') {
    checkCsrf();
    $action=$_POST['action'] ?? '';
    try {
        if ($action==='provider_save') {
            $id=(int)($_POST['id']??0); $code=trim($_POST['code']??''); $name=trim($_POST['name']??'');
            if ($code==='' || $name==='') throw new RuntimeException('Kode dan nama provider wajib diisi.');
            $data=[$code,$name,trim($_POST['service_type']??'Provider internet'),trim($_POST['description']??''),trim($_POST['source_url']??'')];
            if ($id) { $data[]=$id; $st=$pdo->prepare('UPDATE providers SET code=?,name=?,service_type=?,description=?,source_url=? WHERE id=?'); }
            else { $st=$pdo->prepare('INSERT INTO providers(code,name,service_type,description,source_url) VALUES(?,?,?,?,?)'); }
            $st->execute($data); flashExcelSync($pdo, 'Data provider berhasil disimpan.');
            redirect('index.php?page=providers');
        }
        if ($action==='provider_delete') {
            $st=$pdo->prepare('DELETE FROM providers WHERE id=?'); $st->execute([(int)$_POST['id']]);
            flashExcelSync($pdo, 'Provider berhasil dihapus.'); redirect('index.php?page=providers');
        }
        if ($action==='criteria_save') {
            $id=(int)($_POST['id']??0); $code=trim($_POST['code']??''); $name=trim($_POST['name']??'');
            $weight=(float)($_POST['weight']??0); $attribute=$_POST['attribute']??'benefit';
            if ($code==='' || $name==='' || $weight<0 || $weight>1 || !in_array($attribute,['benefit','cost'],true)) throw new RuntimeException('Periksa kembali data kriteria. Bobot harus antara 0 dan 1.');
            $data=[$code,$name,$weight,$attribute];
            if ($id) { $data[]=$id; $st=$pdo->prepare('UPDATE criteria SET code=?,name=?,weight=?,attribute=? WHERE id=?'); }
            else { $st=$pdo->prepare('INSERT INTO criteria(code,name,weight,attribute) VALUES(?,?,?,?)'); }
            $st->execute($data); flashExcelSync($pdo, 'Kriteria berhasil disimpan.'); redirect('index.php?page=criteria');
        }
        if ($action==='criteria_weights_save') {
            $weights=$_POST['weight']??[];
            $pdo->beginTransaction();
            $st=$pdo->prepare('UPDATE criteria SET weight=? WHERE id=?');
            foreach ($weights as $id=>$weight) {
                if (!is_numeric($weight) || (float)$weight<0 || (float)$weight>1) throw new RuntimeException('Bobot harus berupa angka antara 0 dan 1.');
                $st->execute([(float)$weight,(int)$id]);
            }
            $pdo->commit(); flashExcelSync($pdo, 'Bobot kriteria berhasil disimpan.'); redirect('index.php?page=criteria');
        }
        if ($action==='criteria_delete') {
            $st=$pdo->prepare('DELETE FROM criteria WHERE id=?'); $st->execute([(int)$_POST['id']]);
            flashExcelSync($pdo, 'Kriteria berhasil dihapus.'); redirect('index.php?page=criteria');
        }
        if ($action==='matrix_save') {
            $scores=$_POST['score']??[];
            $pdo->beginTransaction();
            $st=$pdo->prepare('INSERT INTO assessments(provider_id,criterion_id,score) VALUES(?,?,?) ON DUPLICATE KEY UPDATE score=VALUES(score)');
            foreach ($scores as $pid=>$items) foreach ($items as $cid=>$score) {
                if ($score==='' || !is_numeric($score) || (float)$score<0) throw new RuntimeException('Semua nilai harus diisi dengan angka nol atau lebih.');
                $st->execute([(int)$pid,(int)$cid,(float)$score]);
            }
            $pdo->commit(); flashExcelSync($pdo, 'Matriks keputusan berhasil disimpan.'); redirect('index.php?page=matrix');
        }
        if ($action==='calculate') {
            $pdo->beginTransaction();
            $pdo->exec("INSERT INTO calculation_history(notes) VALUES('Perhitungan SAW dijalankan')");
            $pdo->commit();
            flash('success','Perhitungan SAW berhasil diperbarui.'); redirect('index.php?page=calculation');
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('danger',$ex instanceof PDOException ? 'Data gagal disimpan. Pastikan kode tidak duplikat dan data valid.' : $ex->getMessage());
        redirect('index.php?page='.$page);
    }
}

$providers=$pdo->query('SELECT * FROM providers ORDER BY code')->fetchAll();
$criteria=$pdo->query('SELECT * FROM criteria ORDER BY code')->fetchAll();
$assessmentRows=$pdo->query('SELECT provider_id,criterion_id,score FROM assessments')->fetchAll();
$matrix=[];
foreach($assessmentRows as $r) $matrix[$r['provider_id']][$r['criterion_id']]=$r['score'];
$totalWeight=array_sum(array_map(fn($c)=>(float)$c['weight'],$criteria));
$complete=true;
foreach($providers as $p) foreach($criteria as $c) if (!isset($matrix[$p['id']][$c['id']])) $complete=false;
$results=[]; $normalized=[];
if ($providers && $criteria && $complete) {
    foreach($criteria as $c) {
        $vals=array_map(fn($p)=>(float)$matrix[$p['id']][$c['id']],$providers);
        $extreme=$c['attribute']==='benefit'?max($vals):min($vals);
        foreach($providers as $p) {
            $x=(float)$matrix[$p['id']][$c['id']];
            // Normalisasi SAW mengikuti atribut setiap kriteria:
            // benefit = nilai alternatif / nilai maksimum; cost = nilai minimum / nilai alternatif.
            $normalized[$p['id']][$c['id']] = ($extreme==0 || ($c['attribute']==='cost' && $x==0)) ? 0 : ($c['attribute']==='benefit' ? $x/$extreme : $extreme/$x);
        }
    }
    foreach($providers as $p) {
        $sum=0; $parts=[];
        foreach($criteria as $c) {
            $part=(float)$c['weight']*$normalized[$p['id']][$c['id']];
            $sum+=$part; $parts[$c['id']]=$part;
        }
        $results[]=['id'=>$p['id'],'code'=>$p['code'],'name'=>$p['name'],'value'=>$sum,'parts'=>$parts];
    }
    usort($results,fn($a,$b)=>$b['value']<=>$a['value']);
}
$best=$results[0]??null;
$flash=getFlash();
function fmt($n): string { return number_format((float)$n,4,',','.'); }
?>
<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>SPK Provider Internet Sekolah</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<link href="assets/style.css" rel="stylesheet"></head>
<body>
<div class="app-shell">
<aside class="sidebar" id="sidebar">
 <div class="brand"><span class="brand-icon"><i class="fa-solid fa-wifi"></i></span><span><b>SPK Provider</b><small>Internet Sekolah</small></span></div>
 <div class="menu-label">MENU UTAMA</div>
 <nav>
 <?php $menus=[['dashboard','Dashboard','fa-chart-pie'],['providers','Data Alternatif','fa-wifi'],['criteria','Data Kriteria','fa-list-check'],['matrix','Matriks Keputusan','fa-table-cells'],['calculation','Perhitungan SAW','fa-calculator'],['ranking','Hasil Perangkingan','fa-trophy']]; foreach($menus as $m): ?>
 <a class="nav-link <?=activePage($m[0],$page)?>" href="index.php?page=<?=$m[0]?>"><i class="fa-solid <?=$m[2]?>"></i><?=$m[1]?></a>
 <?php endforeach; ?>
 </nav>
 <div class="sidebar-bottom"><i class="fa-solid fa-user-shield"></i><span>Laboratorium<br><small>Komputer Sekolah</small></span></div>
 <a class="nav-link mt-2" href="logout.php"><i class="fa-solid fa-right-from-bracket"></i>Keluar</a>
</aside>
<main class="main-area">
 <header class="topbar"><button class="btn btn-light d-lg-none" id="menuToggle"><i class="fa-solid fa-bars"></i></button><div class="breadcrumb mb-0">Halaman <span>/</span> <?=e(match($page){'providers'=>'Data Alternatif','criteria'=>'Data Kriteria','matrix'=>'Matriks Keputusan','calculation'=>'Perhitungan SAW','ranking'=>'Hasil Perangkingan',default=>'Dashboard'})?></div><div class="d-flex align-items-center gap-2"><a class="btn btn-sm btn-outline-success" href="export_excel.php"><i class="fa-solid fa-file-excel me-1"></i> Unduh Excel</a><span class="method-pill"><i class="fa-solid fa-calculator"></i> Metode SAW</span></div></header>
 <div class="content">
 <?php if($flash): ?><div class="alert alert-<?=e($flash[0])?> alert-dismissible fade show"><?=e($flash[1])?><button class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
 <?php if($page==='dashboard'): ?>
 <section class="hero"><div class="hero-content"><span class="eyebrow">SISTEM PENDUKUNG KEPUTUSAN</span><h1>Pemilihan Provider Internet<br>Laboratorium Sekolah</h1><p>Sistem pendukung keputusan untuk membantu pemilihan provider internet menggunakan metode Simple Additive Weighting (SAW).</p><a class="btn btn-light btn-sm fw-semibold" href="index.php?page=ranking">Lihat Perangkingan <i class="fa-solid fa-arrow-right ms-1"></i></a></div><div class="hero-art"><i class="fa-solid fa-wifi"></i></div></section>
 <div class="stats-grid">
  <div class="stat-card"><span>Total Provider</span><b><?=$providers?count($providers):0?></b><small>Alternatif yang dinilai</small></div>
  <div class="stat-card"><span>Total Kriteria</span><b><?=count($criteria)?></b><small>Parameter penilaian</small></div>
  <div class="stat-card"><span>Metode Penilaian</span><b class="stat-method">SAW</b><small>Simple Additive Weighting</small></div>
  <div class="stat-card"><span>Provider Terbaik</span><b class="stat-name"><?=e($best['name']??'Belum ada')?></b><small>Nilai preferensi SAW <?= $best?fmt($best['value']):'-' ?></small></div>
 </div>
 <div class="row g-3 mt-1"><div class="col-lg-6"><div class="panel h-100"><div class="panel-heading"><div><h5>Grafik Perangkingan</h5><small>Perbandingan nilai preferensi setiap provider</small></div></div><canvas id="dashboardChart" height="190"></canvas></div></div><div class="col-lg-6"><div class="panel h-100"><div class="panel-heading"><div><h5>Hasil Perangkingan</h5><small>Urutan hasil perhitungan SAW</small></div><a href="index.php?page=ranking">Lihat semua</a></div><?php if($results): ?><div class="table-responsive"><table class="table align-middle"><thead><tr><th>No</th><th>Provider</th><th>Nilai SAW</th></tr></thead><tbody><?php foreach(array_slice($results,0,5) as $i=>$r): ?><tr><td><?=$i+1?></td><td class="fw-semibold"><?=e($r['name'])?></td><td><?=fmt($r['value'])?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty-state">Lengkapi data matriks untuk melihat hasil.</div><?php endif; ?></div></div></div>
 <?php elseif($page==='providers'): ?>
 <div class="page-heading"><div><h2>Data Alternatif</h2><p>Kelola provider internet yang menjadi alternatif dalam penilaian.</p></div><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#providerModal" onclick="resetProvider()"><i class="fa fa-plus me-1"></i> Tambah Alternatif</button></div>
 <div class="panel"><div class="panel-heading"><div><h5>Daftar Provider</h5><small>Provider yang terdaftar dalam sistem pendukung keputusan.</small></div><span class="soft-badge"><?=count($providers)?> Provider</span></div><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Kode</th><th>Nama Provider</th><th>Jenis Alternatif</th><th class="text-end">Aksi</th></tr></thead><tbody>
 <?php foreach($providers as $p): ?><tr><td><span class="code-chip"><?=e($p['code'])?></span></td><td class="fw-semibold"><?=e($p['name'])?></td><td><?=e($p['service_type'])?></td><td class="text-end"><button class="btn btn-sm btn-outline-primary" onclick='editProvider(<?=json_encode($p,JSON_HEX_APOS|JSON_HEX_QUOT)?>)'>Edit</button> <form class="d-inline" method="post" onsubmit="return confirm('Hapus provider ini?')"><input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="action" value="provider_delete"><input type="hidden" name="id" value="<?=$p['id']?>"><button class="btn btn-sm btn-outline-danger">Hapus</button></form></td></tr><?php endforeach; ?>
 <?php if(!$providers): ?><tr><td colspan="4" class="text-center text-muted py-4">Belum ada provider.</td></tr><?php endif; ?></tbody></table></div></div>
 <div class="info-note mt-3"><i class="fa-solid fa-circle-info"></i> Tambahkan provider internet yang akan dibandingkan melalui sistem pendukung keputusan.</div>
 <?php elseif($page==='criteria'): ?>
 <div class="page-heading"><div><h2>Data Kriteria</h2><p>Kelola kriteria, atribut, dan bobot penilaian.</p></div><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#criteriaModal" onclick="resetCriteria()"><i class="fa fa-plus me-1"></i> Tambah Kriteria</button></div>
 <div class="panel mb-3"><div class="panel-heading"><div><h5>Daftar Kriteria</h5><small>Tambahkan, ubah, atau hapus kriteria yang digunakan dalam penilaian.</small></div><span class="soft-badge"><?=count($criteria)?> Kriteria</span></div><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Kode</th><th>Nama Kriteria</th><th>Bobot</th><th>Atribut</th><th class="text-end">Aksi</th></tr></thead><tbody><?php foreach($criteria as $c): ?><tr><td><span class="code-chip"><?=e($c['code'])?></span></td><td class="fw-semibold"><?=e($c['name'])?></td><td><?=fmt($c['weight'])?></td><td><span class="type-badge <?=$c['attribute']?>"><?=ucfirst($c['attribute'])?></span></td><td class="text-end"><button type="button" class="btn btn-sm btn-outline-primary" onclick='editCriteria(<?=json_encode($c,JSON_HEX_APOS|JSON_HEX_QUOT)?>)'>Edit</button> <form class="d-inline" method="post" onsubmit="return confirm('Hapus kriteria ini? Nilai matriks terkait juga akan terhapus.')"><input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="action" value="criteria_delete"><input type="hidden" name="id" value="<?=$c['id']?>"><button class="btn btn-sm btn-outline-danger">Hapus</button></form></td></tr><?php endforeach; ?><?php if(!$criteria): ?><tr><td colspan="5" class="text-center text-muted py-4">Belum ada kriteria.</td></tr><?php endif; ?></tbody></table></div></div>
 <form method="post"><input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="action" value="criteria_weights_save"><div class="panel"><div class="panel-heading"><div><h5>Pengaturan Bobot</h5><small>Ubah bobot kriteria, lalu simpan agar diterapkan pada perhitungan SAW.</small></div><span class="soft-badge">Total bobot: <?=number_format($totalWeight,2,',','.')?></span></div><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Kode</th><th>Nama Kriteria</th><th>Bobot Penilaian</th><th>Atribut</th></tr></thead><tbody><?php foreach($criteria as $c): ?><tr><td><span class="code-chip"><?=e($c['code'])?></span></td><td class="fw-semibold"><?=e($c['name'])?></td><td><input class="form-control form-control-sm weight-input" type="number" step="0.0001" min="0" max="1" name="weight[<?=$c['id']?>]" value="<?=e(number_format((float)$c['weight'],4,'.',''))?>" required></td><td><span class="type-badge <?=$c['attribute']?>"><?=ucfirst($c['attribute'])?></span></td></tr><?php endforeach; ?></tbody></table></div><div class="panel-footer d-flex justify-content-between align-items-center"><small class="text-muted">Pastikan total bobot seluruh kriteria adalah 1,00. Setelah menambah kriteria, sesuaikan bobot semua kriteria.</small><button class="btn btn-primary">Simpan Bobot</button></div></div></form>
 <?php elseif($page==='matrix'): ?>
 <div class="page-heading"><div><h2>Matriks Keputusan</h2><p>Masukkan nilai setiap provider untuk seluruh kriteria.</p></div></div>
 <?php if(!$providers||!$criteria): ?><div class="alert alert-warning">Tambahkan provider dan kriteria terlebih dahulu.</div><?php else: ?><form method="post"><input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="action" value="matrix_save"><div class="panel"><div class="panel-heading"><div><h5>Matriks Keputusan (X)</h5><small>Nilai dapat diedit dan disimpan ke database.</small></div></div><div class="table-responsive"><table class="table matrix-table"><thead><tr><th>Provider</th><?php foreach($criteria as $c): ?><th><?=e($c['code'])?><small><?=e($c['name'])?></small></th><?php endforeach; ?></tr></thead><tbody><?php foreach($providers as $p): ?><tr><td class="fw-semibold"><?=e($p['name'])?></td><?php foreach($criteria as $c): ?><td><input class="form-control form-control-sm" type="number" step="any" min="0" required name="score[<?=$p['id']?>][<?=$c['id']?>]" value="<?=e($matrix[$p['id']][$c['id']]??'')?>"></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div><div class="panel-footer"><button class="btn btn-primary">Simpan Matriks</button></div></div></form><?php endif; ?>
 <div class="row g-2 mt-2 matrix-legend"><?php foreach($criteria as $c): ?><div class="col-md-3 col-6"><div class="matrix-legend-card"><b><?=e($c['code'])?> - <?=ucfirst($c['attribute'])?></b><small><?=e($c['name'])?></small></div></div><?php endforeach; ?></div>
 <?php elseif($page==='calculation'): ?>
 <div class="page-heading"><div><h2>Perhitungan SAW</h2><p>Tahapan normalisasi dan perhitungan nilai preferensi alternatif.</p></div></div>
 <?php if(!$complete || !$criteria || abs($totalWeight-1)>0.0001): ?><div class="alert alert-warning">Lengkapi semua nilai matriks dan pastikan total bobot sama dengan 1,00 sebelum membaca hasil. Total bobot saat ini: <?=fmt($totalWeight)?></div><?php else: ?>
 <div class="row g-3 mb-3"><div class="col-md-6"><div class="note-box cost"><b>Cost – min(xij) / xij</b><p>Nilai minimum dibagi nilai alternatif.</p></div></div><div class="col-md-6"><div class="note-box benefit"><b>Benefit – xij / max(xij)</b><p>Nilai alternatif dibagi nilai maksimum.</p></div></div></div>
 <div class="panel mb-3"><div class="panel-heading"><div><h5>1. Matriks Normalisasi (R)</h5><small>Hasil normalisasi berdasarkan atribut setiap kriteria.</small></div></div><div class="table-responsive"><table class="table"><thead><tr><th>Provider</th><?php foreach($criteria as $c): ?><th><?=e($c['code'])?></th><?php endforeach; ?></tr></thead><tbody><?php foreach($providers as $p): ?><tr><td class="fw-semibold"><?=e($p['name'])?></td><?php foreach($criteria as $c): ?><td><?=fmt($normalized[$p['id']][$c['id']])?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div></div>
 <div class="panel"><div class="panel-heading"><div><h5>2. Nilai Preferensi (V)</h5><small>Penjumlahan hasil normalisasi dikalikan bobot kriteria.</small></div></div><div class="table-responsive"><table class="table"><thead><tr><th>Provider</th><?php foreach($criteria as $c): ?><th><?=e($c['code'])?> × <?=fmt($c['weight'])?></th><?php endforeach; ?><th>Nilai SAW</th></tr></thead><tbody><?php foreach($results as $r): ?><tr><td class="fw-semibold"><?=e($r['name'])?></td><?php foreach($criteria as $c): ?><td><?=fmt($r['parts'][$c['id']])?></td><?php endforeach; ?><td class="fw-bold text-primary"><?=fmt($r['value'])?></td></tr><?php endforeach; ?></tbody></table></div></div>
 <?php endif; ?>
 <?php elseif($page==='ranking'): ?>
 <div class="page-heading"><div><h2>Hasil Perangkingan</h2><p>Urutan rekomendasi provider berdasarkan nilai preferensi SAW.</p></div><button class="btn btn-outline-primary" onclick="window.print()"><i class="fa fa-print me-1"></i> Cetak</button></div>
 <?php if(!$complete || !$criteria || abs($totalWeight-1)>0.0001): ?><div class="alert alert-warning">Hasil belum dapat ditampilkan. Lengkapi matriks dan pastikan total bobot 1,00.</div><?php else: ?>
 <div class="winner-card"><div><span class="eyebrow">PERINGKAT 1 · PROVIDER TERBAIK</span><h2><?=e($best['name'])?></h2><p>Provider dengan nilai preferensi tertinggi berdasarkan hasil perhitungan SAW.</p></div><strong><?=fmt($best['value'])?></strong></div>
 <div class="panel mt-3"><div class="panel-heading"><div><h5>Grafik Perangkingan</h5><small>Perbandingan nilai preferensi antarprovider.</small></div></div><canvas id="rankingChart" height="110"></canvas></div>
 <div class="panel mt-3"><div class="panel-heading"><div><h5>Tabel Hasil Perangkingan</h5><small>Urutan berdasarkan nilai SAW tertinggi.</small></div></div><div class="table-responsive"><table class="table"><thead><tr><th>Peringkat</th><th>Provider</th><th>Nilai SAW</th><th>Status</th></tr></thead><tbody><?php foreach($results as $i=>$r): ?><tr><td><?=$i+1?></td><td class="fw-semibold"><?=e($r['name'])?></td><td><?=fmt($r['value'])?></td><td><?=$i===0?'<span class="type-badge benefit">Rekomendasi</span>':'—'?></td></tr><?php endforeach; ?></tbody></table></div></div>
 <p class="text-muted small mt-3">Hasil merupakan rekomendasi berdasarkan kriteria, bobot, dan nilai yang dimasukkan. Periksa sumber data sebelum mengambil keputusan nyata.</p>
 <?php endif; ?>
 <?php endif; ?>
 </div>
</main></div>

<!-- Modal Provider -->
<div class="modal fade" id="providerModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content" method="post"><div class="modal-header"><h5 class="modal-title">Data Provider</h5><button class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="action" value="provider_save"><input type="hidden" name="id" id="provider_id"><label class="form-label">Kode</label><input class="form-control mb-3" name="code" id="provider_code" required><label class="form-label">Nama Provider</label><input class="form-control mb-3" name="name" id="provider_name" required><label class="form-label">Jenis Alternatif</label><input class="form-control mb-3" name="service_type" id="provider_type" value="Provider internet"><label class="form-label">Deskripsi</label><textarea class="form-control mb-3" name="description" id="provider_description"></textarea><label class="form-label">URL sumber resmi</label><input class="form-control" type="url" name="source_url" id="provider_source"></div><div class="modal-footer"><button class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Simpan</button></div></form></div></div>
<!-- Modal Criteria -->
<div class="modal fade" id="criteriaModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content" method="post"><div class="modal-header"><h5 class="modal-title">Data Kriteria</h5><button class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><input type="hidden" name="csrf" value="<?=csrf()?>"><input type="hidden" name="action" value="criteria_save"><input type="hidden" name="id" id="criteria_id"><label class="form-label">Kode</label><input class="form-control mb-3" name="code" id="criteria_code" required><label class="form-label">Nama Kriteria</label><input class="form-control mb-3" name="name" id="criteria_name" required><label class="form-label">Bobot (contoh 0.25)</label><input class="form-control mb-3" type="number" step="0.0001" min="0" max="1" name="weight" id="criteria_weight" required><label class="form-label">Atribut</label><select class="form-select" name="attribute" id="criteria_attribute"><option value="benefit">Benefit</option><option value="cost">Cost</option></select></div><div class="modal-footer"><button class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Simpan</button></div></form></div></div>
<script>
function resetProvider(){document.querySelector('#providerModal form').reset();document.getElementById('provider_id').value='';}
function editProvider(p){document.getElementById('provider_id').value=p.id;document.getElementById('provider_code').value=p.code;document.getElementById('provider_name').value=p.name;document.getElementById('provider_type').value=p.service_type;document.getElementById('provider_description').value=p.description||'';document.getElementById('provider_source').value=p.source_url||'';new bootstrap.Modal('#providerModal').show();}
function resetCriteria(){document.querySelector('#criteriaModal form').reset();document.getElementById('criteria_id').value='';}
function editCriteria(c){document.getElementById('criteria_id').value=c.id;document.getElementById('criteria_code').value=c.code;document.getElementById('criteria_name').value=c.name;document.getElementById('criteria_weight').value=c.weight;document.getElementById('criteria_attribute').value=c.attribute;new bootstrap.Modal('#criteriaModal').show();}
document.getElementById('menuToggle')?.addEventListener('click',()=>document.getElementById('sidebar').classList.toggle('show'));
const labels=<?=json_encode(array_column($results,'name'))?>;
const values=<?=json_encode(array_map(fn($r)=>round($r['value'],4),$results))?>;
function makeChart(id){const el=document.getElementById(id);if(!el||!labels.length)return;new Chart(el,{type:'bar',data:{labels,datasets:[{label:'Nilai SAW',data:values,backgroundColor:'#3265e9',borderRadius:7,barThickness:18}]},options:{indexAxis:'y',responsive:true,plugins:{legend:{display:false}},scales:{x:{beginAtZero:true,max:1,grid:{color:'#edf0f5'}},y:{grid:{display:false}}}}});}
makeChart('dashboardChart');makeChart('rankingChart');
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
