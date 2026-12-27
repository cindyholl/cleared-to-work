<!DOCTYPE html>
<html lang="en-CA">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
@page{size:letter;margin:0.7in}
@font-face{font-family:"Inter Tight";font-weight:400;font-style:normal;src:url("fonts/InterTight-Regular.ttf") format("truetype")}
@font-face{font-family:"Inter Tight";font-weight:600;font-style:normal;src:url("fonts/InterTight-SemiBold.ttf") format("truetype")}
body{margin:0;font-family:"Inter Tight",Arial,sans-serif;font-size:11pt;line-height:1.4;color:#0f0e1c}
h1{margin:0 0 6pt;font-size:18pt;font-weight:600;color:#1e1b4b}
h2{margin:0 0 14pt;font-size:14pt;font-weight:600}
.policy{margin:0 0 18pt}
.sign{margin-top:18pt;border-top:1pt solid #8a8996;padding-top:12pt}
.sign img{display:block;width:220px;height:auto;margin-top:8pt}
</style>
</head>
<body>
<p>{{ $companyName }}</p>
<h1>{{ $title }}</h1>
<div class="policy">{!! $bodyHtml !!}</div>
<div class="sign">
<p><b>Signed by {{ $signedName }}</b></p>
<p>{{ $signedDate }}</p>
<img src="{{ $signatureSrc }}" alt="Signature">
</div>
</body>
</html>
