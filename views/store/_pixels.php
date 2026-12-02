<?php
// Per-page Meta + TikTok pixel — independent of the global site pixel.
// Expects: $pixels = ['meta_id'=>'', 'tiktok_id'=>''], optional $pixelEvent (string) + $pixelData (array),
// and $pixelEventId: the order number, the same id the server-side event sends, so the two count once.
// Only with the visitor's yes, where the law asks for it (consent_required()).
$pxMeta = tracking_allowed() ? ($pixels['meta_id'] ?? '') : '';
$pxTk = tracking_allowed() ? ($pixels['tiktok_id'] ?? '') : '';
$pxEvent = $pixelEvent ?? '';
$pxData = $pixelData ?? [];
$pxId = isset($pixelEventId) && $pixelEventId !== '' ? (string) $pixelEventId : '';
$tkEvent = $pxEvent === 'Purchase' ? 'CompletePayment' : ($pxEvent ?: '');
?>
<?php if ($pxMeta): ?>
<script>
!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
fbq('init', <?= json_encode($pxMeta) ?>);
fbq('track', 'PageView');
<?php if ($pxEvent): ?>fbq('track', <?= json_encode($pxEvent) ?>, <?= json_encode($pxData) ?><?= $pxId !== '' ? ', ' . json_encode(['eventID' => $pxId]) : '' ?>);<?php endif; ?>
</script>
<?php endif; ?>
<?php if ($pxTk): ?>
<script>
!function (w, d, t) {
  w.TiktokAnalyticsObject = t; var ttq = w[t] = w[t] || [];
  ttq.methods = ["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie"];
  ttq.setAndDefer = function (t, e) { t[e] = function () { t.push([e].concat(Array.prototype.slice.call(arguments, 0))) } };
  for (var i = 0; i < ttq.methods.length; i++) ttq.setAndDefer(ttq, ttq.methods[i]);
  ttq.load = function (e, n) { var i = "https://analytics.tiktok.com/i18n/pixel/events.js"; ttq._i = ttq._i || {}; ttq._i[e] = []; ttq._i[e]._u = i; ttq._t = ttq._t || {}; ttq._t[e] = +new Date; ttq._o = ttq._o || {}; ttq._o[e] = n || {}; var o = d.createElement("script"); o.type = "text/javascript"; o.async = !0; o.src = i + "?sdkid=" + e + "&lib=" + t; var a = d.getElementsByTagName("script")[0]; a.parentNode.insertBefore(o, a) };
  ttq.load(<?= json_encode($pxTk) ?>);
  ttq.page();
  <?php if ($tkEvent): ?>ttq.track(<?= json_encode($tkEvent) ?>, <?= json_encode($pxData) ?><?= $pxId !== '' ? ', ' . json_encode(['event_id' => $pxId]) : '' ?>);<?php endif; ?>
}(window, document, 'ttq');
</script>
<?php endif; ?>
<?php $pixelEvent = null; $pixelData = null; $pixelEventId = null; ?>
