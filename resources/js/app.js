import './bootstrap';
import draftEditor from './draft-editor';
import slaBadge from './sla-badge';

// Registered before Alpine boots; Livewire ships and starts Alpine itself.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('draftEditor', draftEditor);
    window.Alpine.data('slaBadge', slaBadge);
});
