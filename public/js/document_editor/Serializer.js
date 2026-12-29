(function () {
    'use strict';

    function impl() {
        if (typeof window === 'undefined' || typeof window.LayoutSerializer !== 'object' || !window.LayoutSerializer) {
            throw new Error('document_editor/Serializer.js: window.LayoutSerializer missing — load layout_serializer.js first');
        }
        return window.LayoutSerializer;
    }

    function deserialize(json) {
        return impl().deserialize(json);
    }

    function serialize(layout) {
        return impl().serialize(layout);
    }

    function validate(layout) {
        return impl().validate(layout);
    }

    function load(json) {
        return impl().load(json);
    }

    window.EditorSerializer = {
        deserialize: deserialize,
        serialize:   serialize,
        validate:    validate,
        load:        load
    };
})();