# README screenshots

Makes the pictures in `docs/images/` from the plugin's own template, CSS and AMD modules, with invented data (`mock.js`).

Needs PHP, Node, Playwright with Chromium, Python `markdown`, Font Awesome and a Bootstrap 5 stylesheet. The paths to those are at the top of `pages.js` and `shoot.js`; change them for your machine.

    node dev/build_amd.js
    node dev/screenshots/shoot.js

`stub.php` stands in for a few Moodle functions so the learner report and the start page notice can be rendered without a site.
