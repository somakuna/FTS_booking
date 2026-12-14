{{-- Tab goes from field to field: the "?" tooltip icons next to field labels
     (->tip()) are never a stop, also in modals and after Livewire updates
     (user request 14.12.2026.). The tooltip still shows on mouse hover. --}}
<script data-fts-hint-icons-no-tab>
    (() => {
        const skip = () => document
            .querySelectorAll('.fi-fo-field-label-ctn [x-tooltip]:not([tabindex="-1"])')
            .forEach((icon) => icon.setAttribute('tabindex', '-1'));

        skip();
        document.addEventListener('livewire:navigated', skip);
        new MutationObserver(skip).observe(document.documentElement, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ['tabindex'],
        });
    })();
</script>
