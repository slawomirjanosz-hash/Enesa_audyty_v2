<style>
/* Keep the viewport width stable between short and scrollable screens. */
html{scrollbar-gutter:stable}
/* Native same-origin document transitions keep the old page visible until the next is ready. */
@view-transition{navigation:auto}
::view-transition-group(root){animation-duration:140ms;animation-timing-function:ease-out}
::view-transition-old(root),::view-transition-new(root){animation-duration:140ms;animation-timing-function:ease-out}
@media(prefers-reduced-motion:reduce){@view-transition{navigation:none}::view-transition-group(root),::view-transition-old(root),::view-transition-new(root){animation:none!important}}
</style>
