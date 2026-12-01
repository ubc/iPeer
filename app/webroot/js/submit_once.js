// Stop a form from being sent more than once. Use it on forms where a second
// submit, while the first one is still running, would do the work twice.
//
// Add the class "submit-once" to the form. After the first submit, the page
// refuses more submits of that form and disables its submit buttons.
//
// Optional form attributes:
// - data-wait-message: text to show after the form is sent.
// - data-submit-once-key: also refuse the form for a few seconds after a
//   form with the same key was sent, in any tab of this browser. Give forms
//   that change the same data the same key.
// - data-submit-once-key-field: the name of a form field whose value is
//   added to the end of the key (for example the id of the chosen course).
//   When the field is empty, the form has no key.
// - data-recent-seconds: how long the key refuses the form. The default is
//   DEFAULT_RECENT_MS (10 seconds).
// - data-recent-message: text to show when the key refuses the form.
//
// A submit button can have its own data-submit-once-key, data-recent-seconds
// and data-recent-message. They replace the form's values when the user
// sends the form with that button, so buttons that do different work can
// use different keys.
//
// When the browser does not allow localStorage, the key check is skipped and
// the form is sent.
jQuery(function ($) {
    var DEFAULT_RECENT_MS = 10000;
    var STORAGE_PREFIX = 'ipeer.submitOnce.';

    function storage() {
        try {
            return window.localStorage || null;
        } catch (err) {
            return null;
        }
    }

    // The value of an option from the button that sent the form, or else
    // from the form.
    function option(form, submitter, name) {
        if (submitter && submitter.hasAttribute(name)) {
            return submitter.getAttribute(name);
        }
        return form.attr(name);
    }

    function formKey(form, submitter) {
        var key = option(form, submitter, 'data-submit-once-key');
        var field = form.attr('data-submit-once-key-field');
        if (!key || !field) {
            return key || null;
        }
        // Disabled fields are not sent, so they do not count. (jQuery 1.7's
        // ":enabled" also skips hidden inputs, so check the property.)
        var value = form.find('[name="' + field + '"]').filter(function () {
            return !this.disabled;
        }).val();
        return value ? key + value : null;
    }

    function recentMs(form, submitter) {
        var seconds = parseFloat(option(form, submitter, 'data-recent-seconds'));
        return seconds > 0 ? seconds * 1000 : DEFAULT_RECENT_MS;
    }

    // Return true when a form with this key was sent less than windowMs ago.
    function sentRecently(key, now, windowMs) {
        var store = storage();
        if (!store) {
            return false;
        }
        try {
            var sentAt = parseInt(store.getItem(STORAGE_PREFIX + key), 10);
            // A time in the future means the clock changed: ignore it.
            return !isNaN(sentAt) && sentAt <= now && now - sentAt < windowMs;
        } catch (err) {
            return false;
        }
    }

    function rememberSent(key, now) {
        var store = storage();
        if (!store) {
            return;
        }
        try {
            store.setItem(STORAGE_PREFIX + key, String(now));
        } catch (err) {
            // Storage is full or not allowed: the form is sent anyway.
        }
    }

    // Set the text of the form's status box, or hide the box when text is
    // empty. The box is at the end of the form, so it shows even when some
    // submit buttons are hidden.
    function showMessage(form, text) {
        form.children('.submit-once-message').text(text || '').prop('hidden', !text);
    }

    // True when a file field has no file, or a file whose name does not end
    // with one of the extensions in the field's accept attribute (for
    // example accept=".csv,.txt"). The server refuses such a submit, so it
    // does not count as sent and does not block a corrected retry.
    function hasUnacceptedFile(form) {
        return form.find('input[type="file"]').filter(function () {
            if (!this.value) {
                return true;
            }
            var extensions = (this.getAttribute('accept') || '').split(',')
                .map(function (type) { return $.trim(type).toLowerCase(); })
                .filter(function (type) { return type.charAt(0) === '.'; });
            if (!extensions.length) {
                return false;
            }
            var name = this.value.toLowerCase();
            return !extensions.some(function (extension) {
                return name.slice(-extension.length) === extension;
            });
        }).length > 0;
    }

    var forms = $('form.submit-once');

    // Screen readers announce changes to a status box that is already on the
    // page, so add an empty box now. "message info-message" is the blue info
    // box of ipeer.css.
    forms.append('<p class="submit-once-message message info-message" role="status" hidden></p>');

    // Firefox can restore the disabled state of the buttons when the page
    // loads again (for example after a reload), so enable them.
    forms.find(':submit').prop('disabled', false);

    forms.on('submit', function (e) {
        var form = $(this);
        if (form.data('submitted')) {
            e.preventDefault();
            return false;
        }

        // The button that sent the form, when the browser tells us.
        var submitter = (e.originalEvent && e.originalEvent.submitter) || null;
        var key = formKey(form, submitter);
        var now = Date.now();
        if (key) {
            if (sentRecently(key, now, recentMs(form, submitter))) {
                showMessage(form, option(form, submitter, 'data-recent-message'));
                e.preventDefault();
                return false;
            }
            if (!hasUnacceptedFile(form)) {
                rememberSent(key, now);
            }
        }

        form.data('submitted', true);
        form.find(':submit').prop('disabled', true);
        showMessage(form, form.attr('data-wait-message'));
    });

    // The browser can restore the page from its cache when the user goes
    // back. Let them send the form again in that case (the key check still
    // applies).
    $(window).on('pageshow', function (e) {
        if (e.originalEvent && e.originalEvent.persisted) {
            forms.removeData('submitted').find(':submit').prop('disabled', false);
            forms.each(function () {
                showMessage($(this), '');
            });
        }
    });
});
