@once
@include('partials.dictation')
<style>
.plant-nav a.questionnaire-section-active,.review-section-nav a.questionnaire-section-active{background:var(--brand,var(--green,#1a4d3a));color:#fff;border-color:var(--brand,var(--green,#1a4d3a));box-shadow:inset 0 -3px 0 rgba(255,255,255,.45)}
@media(forced-colors:active){.plant-nav a.questionnaire-section-active,.review-section-nav a.questionnaire-section-active{outline:2px solid Highlight}}
</style>
<script src="{{ asset('js/questionnaire-navigation.js') }}" defer></script>
@endonce
