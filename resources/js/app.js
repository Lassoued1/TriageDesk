import './bootstrap';
import draftEditor from './draft-editor';

// Registered before Alpine boots; Livewire ships and starts Alpine itself.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('draftEditor', draftEditor);
});
