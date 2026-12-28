'use strict';

const fs = require('node:fs');
const path = require('node:path');

// Loads the modular production frontend scripts in the exact browser order (excluding DOM startup listeners).
const MODULES = ['js/core.js', 'js/screens.js', 'js/form.js', 'js/workers.js', 'js/export.js', 'app.js'];

module.exports = function loadAppSource() {
  const assetsDir = path.join(__dirname, '../../public/assets');
  return MODULES.map((file) => {
    let code = fs.readFileSync(path.join(assetsDir, file), 'utf8');
    if (file === 'app.js') {
      const boot = code.indexOf("$('#menu').onclick");
      if (boot > 0) code = code.slice(0, boot);
    }
    return code;
  }).join('\n');
};
