@php
    $o = ($o ?? []) + ['qr' => 24, 'seal' => 26, 'sigW' => 45, 'stack' => false, 'sealOn' => true, 'info' => true];
    $d = $t->d;
    $seal = $t->img(\App\Services\Certificates\Ornaments::seal($t->c('secondary'), $t->c('primary'), $t->fill('paper')));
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
    $sigs = function () use ($t, $signers, $sigWidth, $o) {
        ob_start(); ?>
        <table align="right"><tr>
        <?php foreach ($signers as $s): ?>
            <td style="width:<?= $sigWidth ?>mm; text-align:center; padding-left:4mm; vertical-align:bottom;">
                <div style="height:11mm; text-align:center;"><?php if ($s['image']): ?><img src="<?= $s['image'] ?>" style="height:10mm;" /><?php endif; ?></div>
                <div style="border-top:0.3mm solid <?= $t->c('ink') ?>; font-family:certsans; font-size:8pt; font-weight:bold; color:<?= $t->c('ink') ?>; padding-top:0.8mm;"><?= $t->v($s['name']) ?: '&nbsp;' ?></div>
                <div style="font-family:certsans; font-size:6.6pt; color:<?= $t->c('muted') ?>;"><?= $s['title'] !== '' ? $t->v($s['title']) : $t->en('signatory') ?></div>
            </td>
        <?php endforeach; ?>
        </tr></table>
        <?php return ob_get_clean();
    };
@endphp
@if($o['stack'])
    <table style="width:100%;" dir="ltr"><tr><td style="text-align:center;">{!! $sigs() !!}</td></tr></table>
    <table style="width:100%; margin-top:4mm;" dir="ltr"><tr>
        <td style="vertical-align:bottom;">{!! $info() !!}</td>
        <td style="text-align:right; vertical-align:bottom;">@if($o['sealOn'])<img src="{{ $seal }}" style="width:{{ $o['seal'] }}mm; height:{{ $o['seal'] }}mm;" />@endif</td>
    </tr></table>
@else
    <table style="width:100%;" dir="ltr"><tr>
        <td style="{{ $o['info'] ? 'width:'.($o['qr'] + 64).'mm;' : '' }} vertical-align:bottom;">@if($o['info']){!! $info() !!}@endif</td>
        <td style="text-align:center; vertical-align:bottom;">@if($o['sealOn'])<img src="{{ $seal }}" style="width:{{ $o['seal'] }}mm; height:{{ $o['seal'] }}mm;" />@endif</td>
        <td style="width:{{ count($signers) * ($sigWidth + 4) }}mm; vertical-align:bottom; text-align:right;">{!! $sigs() !!}</td>
    </tr></table>
@endif
