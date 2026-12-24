define(['jquery'], function ($) {
    'use strict';

    return function (renderer) {
        $.widget('mage.SwatchRenderer', renderer, {
            _RenderControls: function () {
                const result = this._super();
                const choice = this.options.jsonConfig.kramkitSwatches;
                if (choice) {
                    this._EmulateSelected(choice);
                }
                return result;
            }
        });
        return $.mage.SwatchRenderer;
    };
});
