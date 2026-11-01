<style>
@font-face{font-family:StudioBody;font-style:normal;font-weight:400;src:url("file://{{ resource_path('fonts/studio/roboto-400.ttf') }}") format("truetype")}
@font-face{font-family:StudioBody;font-style:normal;font-weight:700;src:url("file://{{ resource_path('fonts/studio/roboto-700.ttf') }}") format("truetype")}
@font-face{font-family:StudioHeading;font-style:normal;font-weight:400;src:url("file://{{ resource_path('fonts/studio/roboto-condensed-400.ttf') }}") format("truetype")}
@font-face{font-family:StudioHeading;font-style:normal;font-weight:700;src:url("file://{{ resource_path('fonts/studio/roboto-condensed-700.ttf') }}") format("truetype")}
@page{margin:24px 24px 40px}
.design-studio{font-family:StudioBody,"DejaVu Sans",sans-serif;color:#333;font-size:11px;line-height:1.65}
.design-studio h1,.design-studio h2,.design-studio h3{font-family:StudioHeading,"DejaVu Sans",sans-serif;color:inherit}
.design-studio .section h2{font-size:{{ 23 * $fontScale }}px;font-weight:400;margin:0 0 14px}
.design-studio .section h3{font-size:{{ 17 * $fontScale }}px;font-weight:700;margin:0 0 12px}
.design-studio .section{font-size:{{ 11 * $fontScale }}px;margin:0;page-break-before:always}
.design-studio .section-caption{display:none}
.design-studio .block{padding:28px 65px;margin:0}
.design-studio .block p:last-child{margin-bottom:0}
.design-studio .block-layout-band{text-align:center;padding-top:23px;padding-bottom:23px;page-break-after:avoid}
.design-studio .block-layout-band h2,.design-studio .block-layout-band h3{margin:0}
.design-studio .block-layout-panel{page-break-inside:avoid}
.design-studio .block-type-signature{page-break-inside:avoid}
.design-studio .block-layout-full-bleed{padding:0;line-height:0}
.design-studio .picture{width:100%;max-height:none}
.design-studio .rich blockquote{border:0;margin:0;padding:0;color:inherit;text-align:center;font-family:StudioHeading;font-size:{{ 19 * $fontScale }}px}
.design-studio .pricing th{background:#ffcc3e;color:#222}
.design-studio .pricing td{color:#333}
.design-studio .pricing small{color:#666}
.design-studio .signature{background:#fff;border-color:#ddd;color:#333}
.design-studio .signature-name{color:#333}
.design-studio .footer{bottom:-26px;color:#777;border-color:#ddd}
.design-studio .cover{padding:0;margin:-24px -24px 0;min-height:0;height:1040px;position:relative;background:{{ $snapshot['content']['cover']['color'] }};color:#333;page-break-after:auto}
.design-studio .studio-cover-art{position:absolute;left:0;bottom:0;width:794px;height:985px}
.design-studio .studio-cover-photo{position:absolute;left:0;bottom:0;width:794px;height:529px;overflow:hidden}
.design-studio .studio-cover-photo img{position:absolute;max-width:none;max-height:none}
.design-studio .studio-cover-mask{position:absolute;left:0;top:0;width:794px;height:643px;background:{{ $snapshot['content']['cover']['color'] }}}
.design-studio .studio-cover-slope{position:absolute;left:0;top:642px;width:0;height:0;border-top:163px solid {{ $snapshot['content']['cover']['color'] }};border-right:794px solid transparent}
.design-studio .studio-cover-copy{position:relative;padding:78px 96px}
.design-studio .studio-cover-logo{width:200px;height:auto;margin:0 0 65px}
.design-studio .cover h1{margin:0;font-size:45px;font-weight:400;color:#333;line-height:1.2}
.design-studio .cover .subtitle{font-family:StudioHeading;font-size:21px;line-height:1.5;color:#333;margin-top:48px}
.design-studio .draft{margin:0}
</style>
