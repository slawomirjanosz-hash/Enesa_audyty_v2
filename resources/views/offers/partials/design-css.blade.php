@if($designKey !== \App\Support\OfferDesign::DEFAULT)
body { font-family:'{{ $design['font'] }}'; font-size:{{ $design['body_size'] }}pt; }
.offer-title { text-align:{{ $design['title_align'] }}; margin:22px 0 24px; }
.offer-title-main { font-size:{{ $design['title_size'] }}pt; line-height:1.2; }
.sec-lbl-text { font-size:{{ $design['heading_size'] }}pt; }
.party-inner { background:{{ $design['party_fill'] ? $headerColor : '#FFFFFF' }}; }
.sec-content p { margin:0 0 6px; }
.sec-content ul,.sec-content ol { margin:4px 0; }
@endif
@if($designKey === 'technical')
.doc-ref-num { font-size:14pt; text-align:left; }
.doc-ref-dates { text-align:left; }
.brand-sub { text-align:right; }
.party-accent { width:2px; }
.party-inner { padding:8px 10px; border:1px solid #D9D9D9; }
.party-name { font-size:10pt; }
.sec-block { margin-bottom:14px; }
.sec-content { font-size:9pt; line-height:1.5; }
.price-tbl th,.price-tbl td { padding:4px 6px; font-size:8pt; }
.sum-total td { font-size:10pt; }
@elseif($designKey === 'editorial')
.offer-title { margin:14px 0 18px; }
.brand-sub { font-style:italic; }
.doc-ref-num { font-size:10pt; letter-spacing:1px; }
.offer-title-sub { font-size:10pt; font-style:italic; margin-top:8px; }
.party-accent { width:0; background:#fff; }
.party-inner { border:0; padding:4px 0; }
.party-lbl { font-size:8pt; letter-spacing:1px; }
.sec-lbl-text { font-style:italic; font-weight:normal; }
.sec-block { margin-bottom:12px; }
.sec-content { font-size:10pt; line-height:1.7; }
.price-tbl th { font-size:9pt; padding:6px; }
.price-tbl td { font-size:10pt; padding:6px; }
.footer-info { color:#666; }
@elseif($designKey === 'minimal')
.hdr-tbl td { vertical-align:top; }
.brand-sub { font-size:7pt; }
.doc-ref-num { font-size:8pt; }
.offer-title { margin-top:16px; margin-bottom:18px; }
.offer-title-sub { font-size:8pt; }
.party-accent { width:0; background:#fff; }
.party-inner { border:0; padding:4px 24px 8px 0; }
.party-name { font-size:10pt; }
.party-det { font-size:8pt; line-height:1.5; }
.sec-block { margin-bottom:16px; }
.sec-lbl-text { color:#333; }
.sec-content { font-size:9pt; line-height:1.55; }
.price-tbl th { background:#F1F2F3; font-size:7.5pt; }
.price-tbl td { padding:5px 7px; font-size:8.5pt; }
.sum-total td { background:#F1F2F3; }
@elseif($designKey === 'modern')
.doc-ref-num { text-align:left; font-size:12pt; }
.doc-ref-dates { text-align:left; }
.brand-sub { text-align:right; }
.offer-title { margin:14px 0; }
.offer-title-main { font-weight:bold; }
.offer-title-sub { margin-top:10px; font-size:9pt; }
.party-accent { width:8px; }
.party-inner { padding:7px 14px; border:0; }
.party-lbl { font-size:8pt; margin-bottom:2px; }
.party-det { font-size:8pt; line-height:1.5; }
.sec-block { margin-bottom:12px; }
.sec-lbl-text { font-size:12pt; padding-bottom:4px; }
.sec-content { line-height:1.5; }
.price-tbl th { padding:7px; }
.price-tbl td { padding:7px; }
.sum-total td { padding:9px; }
.footer-spacing { margin:4px 0 6px; }
@endif
