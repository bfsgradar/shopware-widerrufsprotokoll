/* Seite „Widerrufe“ in der Administration. Von Hand geschrieben, kein Build nötig. */
const { Component, Module, Locale, Application, Service } = Shopware;

const de = {
    titel: 'Widerrufe', beschreibung: 'Widerrufe aus dem eingebauten Formular', offen: 'Nur ohne Eingangsbestätigung', laden: 'Wird geladen …',
    leer: 'Keine Widerrufe gefunden.', fehler: 'Die Widerrufe konnten nicht geladen oder gespeichert werden.', eingang: 'Eingang', name: 'Name',
    email: 'E-Mail-Adresse', vertrag: 'Vertragsnummer', kommentar: 'Kommentar', bestaetigung: 'Bestätigung an Kunden', shop: 'Mail an Shop',
    aktion: 'Aktion', erledigt: 'Als bestätigt markieren', zurueck: 'Zurück', weiter: 'Weiter', seite: 'Seite {n} von {von}',
    hinweis: '„Übergeben“ heißt: an den Mailserver oder die Warteschlange übergeben, nicht zugestellt. Zeiten für Deutschland.',
    status: { offen: 'Nicht gemeldet', uebergeben: 'Übergeben', fehler: 'Nicht verschickt', erledigt: 'Selbst bestätigt' },
};
const en = {
    titel: 'Revocation requests', beschreibung: 'Requests from the built-in form', offen: 'Only without acknowledgement', laden: 'Loading …',
    leer: 'No revocation requests found.', fehler: 'The requests could not be loaded or saved.', eingang: 'Received', name: 'Name',
    email: 'Email address', vertrag: 'Contract number', kommentar: 'Comment', bestaetigung: 'Mail to customer', shop: 'Mail to shop',
    aktion: 'Action', erledigt: 'Mark as acknowledged', zurueck: 'Previous', weiter: 'Next', seite: 'Page {n} of {von}',
    hinweis: '“Handed over” means passed to the mail server or queue, not delivered. Times are shown for Germany.',
    status: { offen: 'Not reported', uebergeben: 'Handed over', fehler: 'Not sent', erledigt: 'Acknowledged manually' },
};
Locale.extend('de-DE', { 'bfsgradar-widerrufe': de });
Locale.extend('en-GB', { 'bfsgradar-widerrufe': en });

const zelle = 'padding:10px 12px;text-align:left;vertical-align:top;border-bottom:1px solid var(--color-border-primary-default,#d1d9e0)';

const knopf = 'padding:6px 12px;border:1px solid currentColor;border-radius:4px;background:transparent;color:inherit;cursor:pointer';

Component.register('bfsgradar-widerrufe-liste', {
    template: `
<sw-page class="bfsgradar-widerrufe">
    <template #smart-bar-header><h2>{{ t('titel') }}</h2></template>
    <template #content>
        <div style="padding:24px;max-width:1400px;margin:0 auto">
            <p style="margin-bottom:16px"><label><input type="checkbox" v-model="nurOffen" @change="wechsel(1)"> {{ t('offen') }}</label></p>
            <p role="status" style="margin-bottom:16px">{{ meldung }}</p>
            <div v-if="liste.length" role="region" tabindex="0" :aria-label="t('titel')" style="overflow-x:auto;background:var(--color-elevation-surface-raised,#fff)">
                <table style="width:100%;border-collapse:collapse">
                    <thead><tr><th v-for="s in spalten" :key="s" scope="col" style="${zelle}">{{ t(s) }}</th></tr></thead>
                    <tbody>
                        <tr v-for="w in liste" :key="w.id">
                            <td style="${zelle};white-space:nowrap">{{ zeit(w.eingang) }}</td>
                            <td style="${zelle}">{{ w.vorname }} {{ w.nachname }}</td>
                            <td style="${zelle}">{{ w.email }}</td>
                            <th scope="row" style="${zelle};overflow-wrap:anywhere">{{ w.vertrag }}</th>
                            <td style="${zelle};white-space:pre-wrap;overflow-wrap:anywhere;min-width:180px">{{ w.kommentar }}</td>
                            <td style="${zelle}"><strong v-if="istOffen(w)">{{ t('status.' + w.mail_kunde) }}</strong><template v-else>{{ t('status.' + w.mail_kunde) }}</template></td>
                            <td style="${zelle}">{{ t('status.' + w.mail_shop) }}</td>
                            <td style="${zelle}"><button v-if="istOffen(w) && darfAendern" type="button" style="${knopf}" :aria-label="t('erledigt') + ': ' + w.vertrag" @click="erledigt(w)">{{ t('erledigt') }}</button></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="seiten > 1" style="margin-top:16px">
                <button type="button" style="${knopf}" :disabled="seite <= 1" @click="wechsel(seite - 1)">{{ t('zurueck') }}</button>
                {{ t('seite').replace('{n}', seite).replace('{von}', seiten) }}
                <button type="button" style="${knopf}" :disabled="seite >= seiten" @click="wechsel(seite + 1)">{{ t('weiter') }}</button>
            </p>
            <p style="margin-top:16px">{{ t('hinweis') }}</p>
        </div>
    </template>
</sw-page>`,

    data() {
        return { liste: [], gesamt: 0, jeSeite: 25, seite: 1, nurOffen: false, meldung: '', spalten: ['eingang', 'name', 'email', 'vertrag', 'kommentar', 'bestaetigung', 'shop', 'aktion'] };
    },

    metaInfo() {
        return { title: this.$createTitle() };
    },

    computed: {
        seiten() { return Math.max(1, Math.ceil(this.gesamt / this.jeSeite)); },
        darfAendern() { return Service('acl').can('order:update'); },
    },

    created() { this.laden(); },

    methods: {
        t(k) { return k.split('.').reduce((o, x) => o?.[x], Shopware.Store.get('session').currentLocale === 'de-DE' ? de : en) ?? k; },
        istOffen(w) { return w.mail_kunde === 'offen' || w.mail_kunde === 'fehler'; },
        zeit(s) {
            return new Date(s.replace(' ', 'T') + 'Z').toLocaleString(Shopware.Store.get('session').currentLocale || 'de-DE', { timeZone: 'Europe/Berlin', dateStyle: 'medium', timeStyle: 'medium' });
        },
        anfrage(method, pfad, params) {
            return Application.getContainer('init').httpClient.request({ method, url: '/_action/bfsgradar/widerrufe' + pfad, params, headers: { Authorization: 'Bearer ' + Service('loginService').getToken() } });
        },
        wechsel(n) { this.seite = n; return this.laden(); },
        async laden() {
            this.meldung = this.t('laden');
            try {
                const { data } = await this.anfrage('get', '', { seite: this.seite, offen: this.nurOffen ? 1 : 0 });
                Object.assign(this, { liste: data.widerrufe, gesamt: data.gesamt, jeSeite: data.jeSeite });
                this.meldung = data.gesamt ? data.gesamt + ' ' + this.t('titel') : this.t('leer');
            } catch { this.liste = []; this.meldung = this.t('fehler'); }
        },
        async erledigt(w) {
            try { await this.anfrage('post', '/' + w.id + '/erledigt'); await this.laden(); } catch { this.meldung = this.t('fehler'); }
        },
    },
});

Module.register('bfsgradar-widerrufe', {
    type: 'plugin',
    name: 'bfsgradar-widerrufe',
    title: 'bfsgradar-widerrufe.titel',
    description: 'bfsgradar-widerrufe.beschreibung',
    color: '#9AA8B5',
    icon: 'regular-undo',
    routes: { index: { component: 'bfsgradar-widerrufe-liste', path: 'index', meta: { parentPath: 'sw.settings.index.plugins', privilege: 'order:read' } } },
    settingsItem: { group: 'plugins', to: 'bfsgradar.widerrufe.index', icon: 'regular-undo', privilege: 'order:read' },
});
