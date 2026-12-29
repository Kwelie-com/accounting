(function () {
    'use strict';

    if (!window.TextBoxObject) throw new Error('PlaceholderObject requires window.TextBoxObject (load TextBoxObject.js first)');

    class PlaceholderObject extends window.TextBoxObject {
        static get type() { return 'Placeholder'; }

    }

    window.PlaceholderObject = PlaceholderObject;
})();