/*
 * S150 — les bibliothèques du back-office parlent la langue de la page.
 *
 * Le pied de page rend `trad` (lang/*\/js.php, S119) puis appelle `appliquerLangue()`
 * AVANT `@stack('scripts')` ; il l'appelle une seconde fois APRÈS, parce que des vues
 * rechargent Select2 ou chargent Summernote dans leurs scripts empilés, et qu'un
 * rechargement remet les défauts de la bibliothèque. Les initialisations des vues
 * vivent dans `$(document).ready` : elles lisent les défauts posés ici.
 *
 * - moment : locale `fr` (vendue dans i18n/moment-fr.js) — daterangepicker et le
 *   sélecteur du tableau de bord (tempusdominus) en tirent mois et jours ;
 * - Select2 : textes lus dans `trad` (objet de langue, indépendant du registre AMD que
 *   le rechargement du script efface) ;
 * - datepicker (fengyuanchen) : jours et mois lus dans `trad`, semaine du lundi ; le
 *   FORMAT n'est pas touché, chaque appel le fixe (`yyyy-mm-dd`, lu côté serveur) ;
 * - Summernote : `lang: 'fr-FR'` (textes vendus dans i18n/summernote-fr-FR.js).
 */
(function (window, $) {
    'use strict';

    function langueDeLaPage() {
        return String(document.documentElement.lang || 'fr').toLowerCase().split('-')[0];
    }

    function avecNombre(texte, n) {
        return String(texte).replace(':n', n);
    }

    function appliquerLangue() {
        var langue = langueDeLaPage();
        var trad = window.trad || {};

        if (window.moment && window.moment.locales && window.moment.locales().indexOf(langue) !== -1) {
            window.moment.locale(langue);
        }

        if ($ && $.fn && $.fn.select2 && $.fn.select2.defaults && trad.select2_no_results) {
            $.fn.select2.defaults.set('language', {
                noResults: function () { return trad.select2_no_results; },
                searching: function () { return trad.select2_searching; },
                loadingMore: function () { return trad.select2_loading_more; },
                inputTooShort: function (args) { return avecNombre(trad.select2_input_too_short, args.minimum - args.input.length); },
                inputTooLong: function (args) { return avecNombre(trad.select2_input_too_long, args.input.length - args.maximum); },
                maximumSelected: function (args) { return avecNombre(trad.select2_maximum_selected, args.maximum); },
                errorLoading: function () { return trad.select2_error_loading; },
                removeAllItems: function () { return trad.select2_remove_all; },
                removeItem: function () { return trad.select2_remove_item; }
            });
        }

        if ($ && $.fn && $.fn.datepicker && $.fn.datepicker.setDefaults && trad.days_long) {
            $.fn.datepicker.setDefaults({
                days: trad.days_long,
                daysShort: trad.days_short,
                daysMin: trad.days_of_week,
                months: trad.month_names,
                monthsShort: trad.months_short,
                weekStart: 1
            });
        }

        if ($ && $.summernote && $.summernote.options && $.summernote.lang && $.summernote.lang['fr-FR'] && langue === 'fr') {
            $.summernote.options.lang = 'fr-FR';
        }
    }

    window.appliquerLangue = appliquerLangue;
    appliquerLangue();
})(window, window.jQuery);
