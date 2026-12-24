(function () {
    'use strict';

    var configElement = document.getElementById('iems-h5p-config');

    if (!configElement) {
        return;
    }

    var integration;

    try {
        integration = JSON.parse(configElement.textContent || '{}');
    } catch (error) {
        return;
    }

    window.H5P = window.H5P || {};
    window.H5P.externalEmbed = true;
    window.H5P.preventInit = true;
    window.H5PIntegration = integration;
})();
