@php
    $o = ($o ?? []) + ['qr' => 24, 'seal' => 26, 'sigW' => 45, 'stack' => false, 'sealOn' => true, 'info' => true];
    $d = $t->d;
    $seal = $t->seal();
    if (! $t->qrOn()) { $o['qr'] = 0; }
    $signers = $t->signers(3);
    if (! $signers) { $signers = [['name' => '', 'title' => '', 'image' => null]]; }
    $sigWidth = $o['sigW'];
    $info = function () use ($t, $d, $o) {
        ob_start(); ?>
        <table><tr>
            <?php if ($o['qr'] > 0): ?>
            <td style="width:<?= $o['qr'] + 1 ?>mm; vertical-align:middle;"><img src="<?= $t->qr() ?>" style="width:<?= $o['qr'] ?>mm; height:<?= $o['qr'] ?>mm;" /></td>
            <?php endif; ?>
            <td style="vertical-align:middle; padding-left:<?= $o['qr'] > 0 ? 2 : 0 ?>mm; font-family:certsans; font-size:6.8pt; line-height:1.5; color:<?= $t->c('muted') ?>;">
                <div><?= $t->en('serial') ?></div><div style="font-size:8.6pt; font-weight:bold; color:<?= $t->c('ink') ?>; letter-spacing:0.4pt;"><?= e($d->serialNo) ?></div>
                <div style="padding-top:0.8mm;"><?= $t->en('issued_on') ?></div><div style="font-size:8.2pt; font-weight:bold; color:<?= $t->c('ink') ?>;"><?= e($t->date($d->issueDate)) ?></div>
                <div style="padding-top:0.8mm;"><?= $t->en('code') ?>: <b style="color:<?= $t->c('ink') ?>; letter-spacing:0.5pt;"><?= e($d->verifyCode) ?></b></div>
            </td>
        </tr></table>
        <?php return ob_get_clean();
    };
    // Pictures in one row and names under them in the next, set straight into the outer table: a name in the picture's cell, or in a
    // nested table, is broken into pieces by mPDF.
    $row = fn (callable $cell) => implode('', array_map(fn ($s) => '<td style="width:4mm;"></td><td style="width:'.$sigWidth.'mm; text-align:center; font-family:certsans; '.$cell($s).'</td>', $signers));
    $pictures = $row(fn ($s) => 'height:11mm; vertical-align:bottom;">'.($s['image'] ? '<img src="'.$s['image'].'" style="height:10mm;" />' : ''));
    $names = $row(fn ($s) => 'border-top:0.3mm solid '.$t->c('ink').'; padding-top:0.8mm; font-size:6.6pt; color:'.$t->c('muted').';"><div style="font-size:8pt; font-weight:bold; color:'.$t->c('ink').';">'
        .($t->v($s['name']) ?: '&nbsp;').'</div><div>'.($s['title'] !== '' ? $t->v($s['title']) : $t->en('signatory')).'</div>');
@endphp
@if($o['stack'])
    <table align="center" dir="ltr"><tr>{!! $pictures !!}</tr><tr>{!! $names !!}</tr></table>
    <table style="width:100%; margin-top:4mm;" dir="ltr"><tr>
        <td style="vertical-align:bottom;">{!! $info() !!}</td>
        <td style="text-align:right; vertical-align:bottom;">@if($o['sealOn'])<img src="{{ $seal }}" style="width:{{ $o['seal'] }}mm; height:{{ $o['seal'] }}mm;" />@endif</td>
    </tr></table>
@else
    <table style="width:100%;" dir="ltr"><tr>
        <td rowspan="2" style="{{ $o['info'] ? 'width:'.($o['qr'] + 64).'mm;' : '' }} vertical-align:bottom;">@if($o['info']){!! $info() !!}@endif</td>
        <td rowspan="2" style="text-align:center; vertical-align:bottom;">@if($o['sealOn'])<img src="{{ $seal }}" style="width:{{ $o['seal'] }}mm; height:{{ $o['seal'] }}mm;" />@endif</td>
        {!! $pictures !!}
    </tr><tr>{!! $names !!}</tr></table>
@endif
