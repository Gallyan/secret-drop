import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import * as SecretCrypto from '../../resources/js/crypto.js';
import secretForm from '../../resources/js/components/secret-form.js';

const qrCodeToDataURL = vi.hoisted(() => vi.fn(async (content) => `data:image/png;qr,${content}`));

vi.mock('qrcode', () => ({ default: { toDataURL: qrCodeToDataURL } }));

const MAX_FILE_SIZE = 10 * 1024 * 1024;
const MAX_TEXT_CHARS = 50000;
const MIN_PASSPHRASE_LENGTH = 12;

/** Clés réellement consommées par le composant, valeurs sentinelles pour les assertions. */
const TRANSLATIONS = {
    crypto_passphrase_too_short: 'PASSPHRASE_TOO_SHORT',
    crypto_not_supported: 'CRYPTO_NOT_SUPPORTED',
    crypto_creation_error: 'CREATION_ERROR',
    crypto_enter_secret: 'ENTER_SECRET',
    crypto_select_file: 'SELECT_FILE',
    text_too_large: 'TEXT_TOO_LARGE',
    file_too_large: 'FILE_TOO_LARGE',
    qr_generation_failed: 'QR_FAILED',
    crypto_clipboard_failed: 'CLIPBOARD_FAILED',
    passphrase_min_length: 'MIN',
    passphrase_lowercase: 'LOWER',
    passphrase_uppercase: 'UPPER',
    passphrase_digit: 'DIGIT',
    passphrase_special: 'SPECIAL',
    passphrase_criteria_all: 'ALL_MET',
    passphrase_criteria_status: ':met/:total missing :missing',
};

function jsonResponse(body, { ok = true, status = 200 } = {}) {
    return {
        ok,
        status,
        headers: { get: () => null },
        json: async () => body,
    };
}

function createForm(overrides = {}) {
    const form = secretForm();

    form.$el = document.createElement('div');
    form.$nextTick = (callback) => {
        callback?.();
    };

    return Object.assign(form, overrides);
}

function capturedBody(call) {
    return call[1].body;
}

describe('secretForm', () => {
    beforeEach(() => {
        window.translations = { ...TRANSLATIONS };
        window.SecretCrypto = { ...SecretCrypto };
        global.fetch = vi.fn(async () => jsonResponse({ token: 'tok_abcdef123456' }));
        document.head.innerHTML = '<meta name="csrf-token" content="csrf-value">';
        document.body.innerHTML = '';
    });

    afterEach(() => {
        delete window.translations;
        delete window.SecretCrypto;
    });

    describe('longueur minimale de la phrase secrète', () => {
        it('refuse une phrase secrète de 11 caractères sans appeler le serveur', async () => {
            const form = createForm({ secret: 'hello', passphrase: 'a'.repeat(MIN_PASSPHRASE_LENGTH - 1) });

            await form.handleSubmit();

            expect(global.fetch).not.toHaveBeenCalled();
            expect(form.error).toBe(TRANSLATIONS.crypto_passphrase_too_short);
            expect(form.isSubmitting).toBe(false);
            expect(form.shareUrl).toBeNull();
        });

        it('ouvre les options avancées pour montrer les critères quand elle est trop courte', async () => {
            const form = createForm({ secret: 'hello', passphrase: 'short' });

            expect(form.showAdvanced).toBe(false);

            await form.handleSubmit();

            expect(form.showAdvanced).toBe(true);
        });

        it('accepte exactement 12 caractères', async () => {
            const encryptSecret = vi.spyOn(window.SecretCrypto, 'encryptSecret')
                .mockResolvedValue({ ciphertext: 'ct', iv: 'iv', salt: 's', iv2: 'iv2', keyMaterial: 'k'.repeat(43), version: 1 });
            const form = createForm({ secret: 'hello', passphrase: 'a'.repeat(MIN_PASSPHRASE_LENGTH) });

            await form.handleSubmit();

            expect(form.error).toBeNull();
            expect(global.fetch).toHaveBeenCalledTimes(1);
            expect(encryptSecret).toHaveBeenCalledWith('hello', 'a'.repeat(MIN_PASSPHRASE_LENGTH));
        });

        it('autorise une phrase secrète vide et n’ajoute alors aucune couche', async () => {
            const encryptSecret = vi.spyOn(window.SecretCrypto, 'encryptSecret')
                .mockResolvedValue({ ciphertext: 'ct', iv: 'iv', salt: null, iv2: null, keyMaterial: 'k'.repeat(43), version: 1 });
            const form = createForm({ secret: 'hello', passphrase: '' });

            await form.handleSubmit();

            expect(form.error).toBeNull();
            expect(encryptSecret).toHaveBeenCalledWith('hello', null);
            expect(form.passphraseUsed).toBe(false);

            const payload = JSON.parse(capturedBody(global.fetch.mock.calls[0]));
            expect(payload.cipher_meta.has_passphrase).toBe(false);
            expect(payload.cipher_meta.salt).toBeUndefined();
        });

        it('traite une phrase secrète faite uniquement d’espaces comme vide', async () => {
            const encryptSecret = vi.spyOn(window.SecretCrypto, 'encryptSecret')
                .mockResolvedValue({ ciphertext: 'ct', iv: 'iv', salt: null, iv2: null, keyMaterial: 'k'.repeat(43), version: 1 });
            const form = createForm({ secret: 'hello', passphrase: '      ' });

            expect(form.isPassphraseTooShort()).toBe(false);

            await form.handleSubmit();

            expect(form.error).toBeNull();
            expect(encryptSecret).toHaveBeenCalledWith('hello', null);
        });

        it('isPassphraseTooShort ne se déclenche que sur une saisie non vide trop courte', () => {
            const form = createForm();

            form.passphrase = '';
            expect(form.isPassphraseTooShort()).toBe(false);

            form.passphrase = 'a'.repeat(MIN_PASSPHRASE_LENGTH - 1);
            expect(form.isPassphraseTooShort()).toBe(true);

            form.passphrase = 'a'.repeat(MIN_PASSPHRASE_LENGTH);
            expect(form.isPassphraseTooShort()).toBe(false);
            expect(form.hasMinLength()).toBe(true);
        });
    });

    describe('cohérence du trim de la phrase secrète', () => {
        it('ignore les espaces de bord dans les contrôles de longueur', () => {
            const form = createForm({ passphrase: `   ${'a'.repeat(MIN_PASSPHRASE_LENGTH)}   ` });

            expect(form.trimmedPassphrase()).toBe('a'.repeat(MIN_PASSPHRASE_LENGTH));
            expect(form.hasMinLength()).toBe(true);
            expect(form.isPassphraseTooShort()).toBe(false);
        });

        it('rejette une phrase secrète courte rembourrée d’espaces', async () => {
            const form = createForm({ secret: 'hello', passphrase: '     short     ' });

            expect(form.hasMinLength()).toBe(false);
            expect(form.isPassphraseTooShort()).toBe(true);

            await form.handleSubmit();

            expect(global.fetch).not.toHaveBeenCalled();
            expect(form.error).toBe(TRANSLATIONS.crypto_passphrase_too_short);
        });

        it('calcule la force sur la version trimmée', () => {
            const padded = createForm({ passphrase: '   Abcdef123456!   ' });
            const trimmed = createForm({ passphrase: 'Abcdef123456!' });

            expect(padded.getPassphraseStrength()).toBe(trimmed.getPassphraseStrength());
            expect(padded.getPassphraseStrengthClass()).toBe(trimmed.getPassphraseStrengthClass());
        });

        it('évalue les critères de composition sur la version trimmée', () => {
            const form = createForm({ passphrase: '   Abcdef123456!   ' });

            expect(form.hasLowercase()).toBe(true);
            expect(form.hasUppercase()).toBe(true);
            expect(form.hasDigit()).toBe(true);
            expect(form.hasSpecial()).toBe(true);
        });

        it('ne compte pas les espaces de bord comme caractère spécial', () => {
            const form = createForm({ passphrase: '  abcdefghijkl  ' });

            expect(form.hasSpecial()).toBe(false);
            expect(form.hasUppercase()).toBe(false);
            expect(form.hasDigit()).toBe(false);
        });

        it('chiffre avec la phrase secrète trimmée', async () => {
            const encryptSecret = vi.spyOn(window.SecretCrypto, 'encryptSecret')
                .mockResolvedValue({ ciphertext: 'ct', iv: 'iv', salt: 'salt', iv2: 'iv2', keyMaterial: 'k'.repeat(43), version: 1 });
            const form = createForm({ secret: 'hello', passphrase: '  correct horse battery  ' });

            await form.handleSubmit();

            expect(encryptSecret).toHaveBeenCalledWith('hello', 'correct horse battery');
        });

        it('chiffre le fichier avec la phrase secrète trimmée', async () => {
            const encryptFile = vi.spyOn(window.SecretCrypto, 'encryptFile')
                .mockResolvedValue({
                    encryptedBlob: new Blob(['x']),
                    iv: 'iv',
                    salt: 'salt',
                    iv2: 'iv2',
                    keyMaterial: 'k'.repeat(43),
                    version: 1,
                });
            const file = new File(['payload'], 'note.txt', { type: 'text/plain' });
            const form = createForm({ mode: 'file', file, passphrase: '  correct horse battery  ' });

            await form.handleSubmit();

            expect(encryptFile).toHaveBeenCalledWith(file, 'correct horse battery');
        });
    });

    describe('limites de taille et bascule de mode', () => {
        it('compte le secret en caractères, pas en octets UTF-8', () => {
            const form = createForm({ secret: 'éàü' });

            expect(form.secretLength()).toBe(3);
            expect(form.isSecretTooLong()).toBe(false);
        });

        it('accepte 50 000 caractères et refuse 50 001', () => {
            const form = createForm({ secret: 'a'.repeat(MAX_TEXT_CHARS) });
            expect(form.isSecretTooLong()).toBe(false);

            form.secret = 'a'.repeat(MAX_TEXT_CHARS + 1);
            expect(form.isSecretTooLong()).toBe(true);
        });

        it('refuse l’envoi d’un texte trop long sans appeler le serveur', async () => {
            const form = createForm({ secret: 'a'.repeat(MAX_TEXT_CHARS + 1) });

            await form.handleSubmit();

            expect(global.fetch).not.toHaveBeenCalled();
            expect(form.error).toBe(TRANSLATIONS.text_too_large);
        });

        it('accepte un texte multi-octets sous la limite en caractères', async () => {
            const form = createForm({ secret: 'é'.repeat(MAX_TEXT_CHARS / 2 + 1) });

            expect(form.secretLength()).toBeLessThan(MAX_TEXT_CHARS);

            await form.handleSubmit();

            expect(form.error).toBeNull();
            expect(global.fetch).toHaveBeenCalledTimes(1);
        });

        it('affiche le compteur en caractères', () => {
            const form = createForm({ secret: 'é'.repeat(1234) });

            expect(form.secretCounterLabel()).toBe(
                `${(1234).toLocaleString()} / ${MAX_TEXT_CHARS.toLocaleString()}`
            );
        });

        it('formate le compteur dans la langue de la page, pas celle du navigateur', () => {
            document.documentElement.lang = 'fr';
            const form = createForm({ secret: 'a'.repeat(1234) });

            expect(form.secretCounterLabel()).toBe('1\u202f234 / 50\u202f000');

            document.documentElement.lang = 'en';
            expect(form.secretCounterLabel()).toBe('1,234 / 50,000');

            document.documentElement.removeAttribute('lang');
        });

        it('refuse un texte vide ou blanc', async () => {
            const form = createForm({ secret: '   ' });

            await form.handleSubmit();

            expect(global.fetch).not.toHaveBeenCalled();
            expect(form.error).toBe(TRANSLATIONS.crypto_enter_secret);
        });

        it('accepte un fichier de 10 Mo pile et refuse un octet de plus', () => {
            const form = createForm();

            form.selectFile({ name: 'ok.bin', size: MAX_FILE_SIZE, type: 'application/octet-stream' });
            expect(form.error).toBeNull();
            expect(form.file).not.toBeNull();

            form.selectFile({ name: 'too-big.bin', size: MAX_FILE_SIZE + 1, type: 'application/octet-stream' });
            expect(form.error).toBe(TRANSLATIONS.file_too_large);
            expect(form.file.name).toBe('ok.bin');
        });

        it('refuse l’envoi en mode fichier sans fichier sélectionné', async () => {
            const form = createForm({ mode: 'file', file: null });

            await form.handleSubmit();

            expect(global.fetch).not.toHaveBeenCalled();
            expect(form.error).toBe(TRANSLATIONS.crypto_select_file);
        });

        it('bascule de mode et remet l’erreur à zéro', () => {
            const form = createForm({ error: 'boom' });

            form.setModeFile();
            expect(form.mode).toBe('file');
            expect(form.error).toBeNull();

            form.error = 'boom again';
            form.setModeText();
            expect(form.mode).toBe('text');
            expect(form.error).toBeNull();
        });

        it('vide le champ fichier lors du retrait', () => {
            document.body.innerHTML = '<input type="file" id="file-input">';
            const form = createForm({ file: { name: 'a.bin', size: 10 } });

            expect(form.fileName()).toBe('a.bin');

            form.removeFile();

            expect(form.file).toBeNull();
            expect(document.getElementById('file-input').value).toBe('');
        });
    });

    describe('charge utile envoyée au serveur', () => {
        it('envoie uniquement le chiffré et les métadonnées, jamais le clair ni la clé', async () => {
            const plaintext = 'valeur ultra confidentielle';
            const form = createForm({
                secret: plaintext,
                expiration: '1h',
                maxViews: 3,
                creatorEmail: '  alice@example.test  ',
            });

            await form.handleSubmit();

            const rawBody = capturedBody(global.fetch.mock.calls[0]);
            const payload = JSON.parse(rawBody);

            expect(payload.type).toBe('text');
            expect(payload.expiration).toBe('1h');
            expect(payload.max_views).toBe(3);
            expect(payload.creator_email).toBe('alice@example.test');
            expect(payload.split_mode).toBe(false);
            expect(payload.cipher_meta).toEqual({
                alg: 'AES-256-GCM',
                iv: expect.any(String),
                version: 1,
                has_passphrase: false,
            });

            const keyMaterial = form.shareUrl.split('#')[1].substring(1);
            expect(keyMaterial).toHaveLength(43);
            expect(rawBody).not.toContain(plaintext);
            expect(rawBody).not.toContain(keyMaterial);
            expect(Object.keys(payload)).toEqual([
                'type', 'ciphertext', 'cipher_meta', 'expiration', 'max_views', 'creator_email', 'split_mode',
            ]);
        });

        it('normalise max_views et creator_email vides en null', async () => {
            const form = createForm({ secret: 'hello', maxViews: null, creatorEmail: '   ' });

            await form.handleSubmit();

            const payload = JSON.parse(capturedBody(global.fetch.mock.calls[0]));
            expect(payload.max_views).toBeNull();
            expect(payload.creator_email).toBeNull();
        });

        it('déclare la couche passphrase dans cipher_meta sans transmettre la phrase secrète', async () => {
            const passphrase = 'correct horse battery';
            const form = createForm({ secret: 'hello', passphrase, splitMode: true });

            await form.handleSubmit();

            const rawBody = capturedBody(global.fetch.mock.calls[0]);
            const payload = JSON.parse(rawBody);

            expect(payload.split_mode).toBe(true);
            expect(payload.cipher_meta.has_passphrase).toBe(true);
            expect(payload.cipher_meta.kdf).toBe('PBKDF2-SHA256-600k');
            expect(payload.cipher_meta.salt).toEqual(expect.any(String));
            expect(payload.cipher_meta.iv2).toEqual(expect.any(String));
            expect(rawBody).not.toContain(passphrase);
            expect(rawBody).not.toContain(form.shareKey.substring(1));
            expect(form.passphraseUsed).toBe(true);
        });

        it('envoie le fichier en multipart sans nom de fichier ni clé en clair', async () => {
            const form = createForm({
                mode: 'file',
                file: new File(['contenu du fichier'], 'facture-secrete.txt', { type: 'text/plain' }),
                splitMode: true,
                maxViews: 2,
                creatorEmail: ' bob@example.test ',
            });

            await form.handleSubmit();

            expect(form.error).toBeNull();

            const body = capturedBody(global.fetch.mock.calls[0]);
            expect(body).toBeInstanceOf(FormData);
            expect(body.get('type')).toBe('file');
            expect(body.get('split_mode')).toBe('1');
            expect(body.get('max_views')).toBe('2');
            expect(body.get('creator_email')).toBe('bob@example.test');
            expect(body.get('filename')).toBeNull();
            expect(body.get('mime')).toBeNull();

            const cipherMeta = JSON.parse(body.get('cipher_meta'));
            expect(cipherMeta.has_passphrase).toBe(false);
            expect(JSON.stringify(cipherMeta)).not.toContain(form.shareKey.substring(1));
        });

        it('remonte le message d’erreur du serveur', async () => {
            global.fetch = vi.fn(async () => jsonResponse({ message: 'Trop de secrets' }, { ok: false, status: 422 }));
            const form = createForm({ secret: 'hello' });

            await form.handleSubmit();

            expect(form.error).toBe('Trop de secrets');
            expect(form.shareUrl).toBeNull();
        });

        it('échoue proprement quand WebCrypto est indisponible', async () => {
            window.SecretCrypto.isCryptoAvailable = () => false;
            const form = createForm({ secret: 'hello' });

            await form.handleSubmit();

            expect(global.fetch).not.toHaveBeenCalled();
            expect(form.error).toBe(TRANSLATIONS.crypto_not_supported);
        });
    });

    describe('construction du lien de partage', () => {
        const keyMaterial = 'k'.repeat(43);

        it('place la clé dans le fragment hors mode séparé', () => {
            const form = createForm({ splitMode: false });

            form.buildShareUrl('tok123', keyMaterial, false);

            expect(form.shareUrl).toBe(`${window.location.origin}/s/tok123#A${keyMaterial}`);
            expect(form.shareKey).toBeNull();
            expect(form.passphraseUsed).toBe(false);
        });

        it('garde la clé hors de l’URL en mode séparé', () => {
            const form = createForm({ splitMode: true });

            form.buildShareUrl('tok123', keyMaterial, true);

            expect(form.shareUrl).toBe(`${window.location.origin}/s/tok123`);
            expect(form.shareUrl).not.toContain('#');
            expect(form.shareUrl).not.toContain(keyMaterial);
            expect(form.shareKey).toBe(`A${keyMaterial}`);
            expect(form.passphraseUsed).toBe(true);
        });

        it('réinitialise l’état sensible via reset()', () => {
            const form = createForm({ splitMode: true, passphrase: 'abcdefghijkl', secret: 'hello' });
            form.buildShareUrl('tok123', keyMaterial, true);

            form.reset();

            expect(form.shareUrl).toBeNull();
            expect(form.shareKey).toBeNull();
            expect(form.passphrase).toBe('');
            expect(form.secret).toBe('');
            expect(form.splitMode).toBe(false);
            expect(form.passphraseUsed).toBe(false);
        });

        describe('focus une fois le bloc affiché', () => {
            beforeEach(() => {
                vi.useFakeTimers();
            });

            afterEach(() => {
                vi.useRealTimers();
            });

            it('place le focus sur le titre de succès au tour où Alpine l’affiche', () => {
                const successHeading = { focus: vi.fn() };
                const form = createForm({ $refs: { successHeading } });

                form.buildShareUrl('tok123', keyMaterial, false);

                expect(successHeading.focus).not.toHaveBeenCalled();

                vi.runAllTimers();

                expect(successHeading.focus).toHaveBeenCalledOnce();
            });

            it('rend le focus au champ du secret après reset()', () => {
                const secretInput = { focus: vi.fn() };
                const form = createForm({ $refs: { secretInput } });

                form.reset();

                expect(secretInput.focus).not.toHaveBeenCalled();

                vi.runAllTimers();

                expect(secretInput.focus).toHaveBeenCalledOnce();
            });
        });
    });

    describe('QR codes', () => {
        const keyMaterial = 'k'.repeat(43);

        beforeEach(() => {
            qrCodeToDataURL.mockClear();
        });

        it('encode le lien complet, clé comprise, hors mode séparé', async () => {
            const form = createForm({ splitMode: false });
            form.buildShareUrl('tok123', keyMaterial, false);

            await form.toggleQrCode();

            expect(qrCodeToDataURL).toHaveBeenCalledOnce();
            expect(qrCodeToDataURL.mock.calls[0][0]).toBe(form.shareUrl);
            expect(form.qrKeyDataUrl).toBeNull();
            expect(form.showQrCode).toBe(true);
        });

        it('sépare le lien et la clé dans deux QR codes en mode séparé', async () => {
            const form = createForm({ splitMode: true });
            form.buildShareUrl('tok123', keyMaterial, false);

            await form.toggleQrCode();

            const encoded = qrCodeToDataURL.mock.calls.map(([content]) => content);

            expect(encoded).toEqual([form.shareUrl, form.shareKey]);
            expect(encoded[0]).not.toContain(keyMaterial);
            expect(form.qrCodeDataUrl).toBe(`data:image/png;qr,${form.shareUrl}`);
            expect(form.qrKeyDataUrl).toBe(`data:image/png;qr,${form.shareKey}`);
        });

        it('oublie les deux QR codes via reset()', async () => {
            const form = createForm({ splitMode: true });
            form.buildShareUrl('tok123', keyMaterial, false);
            await form.toggleQrCode();

            form.reset();

            expect(form.qrCodeDataUrl).toBeNull();
            expect(form.qrKeyDataUrl).toBeNull();
        });

        it('n’affiche aucun QR code partiel si la génération échoue', async () => {
            qrCodeToDataURL
                .mockImplementationOnce(async (content) => `data:image/png;qr,${content}`)
                .mockRejectedValueOnce(new Error('boom'));
            const form = createForm({ splitMode: true });
            form.buildShareUrl('tok123', keyMaterial, false);

            await form.toggleQrCode();

            expect(form.qrCodeDataUrl).toBeNull();
            expect(form.qrKeyDataUrl).toBeNull();
            expect(form.showQrCode).toBe(false);
            expect(form.error).toBe('QR_FAILED');
        });
    });

    describe('validation avant chiffrement', () => {
        it('signale le secret manquant sans passer en chiffrement et rend le focus au champ', async () => {
            vi.useFakeTimers();
            const secretInput = { focus: vi.fn() };
            const form = createForm({ secret: '', $refs: { secretInput } });

            await form.handleSubmit();
            vi.runAllTimers();
            vi.useRealTimers();

            expect(form.isSubmitting).toBe(false);
            expect(global.fetch).not.toHaveBeenCalled();
            expect(form.error).toBe(TRANSLATIONS.crypto_enter_secret);
            expect(secretInput.focus).toHaveBeenCalledOnce();
        });

        it('efface l’erreur de contenu manquant dès que le contenu arrive, mais pas les autres erreurs', () => {
            const form = createForm({ error: TRANSLATIONS.crypto_enter_secret });

            form.clearMissingContentError();
            expect(form.error).toBeNull();

            form.error = TRANSLATIONS.crypto_creation_error;
            form.clearMissingContentError();
            expect(form.error).toBe(TRANSLATIONS.crypto_creation_error);
        });
    });

    describe('sécurité max', () => {
        function formWithExpirations(overrides = {}) {
            const form = createForm(overrides);

            form.$el.innerHTML = '<select x-model="expiration"><option value="1h"></option><option value="7d"></option></select>';

            return form;
        }

        beforeEach(() => {
            vi.useFakeTimers();
        });

        afterEach(() => {
            vi.useRealTimers();
        });

        it('applique 1 lecture, l’expiration la plus courte et le mode séparé, puis se déclare active', async () => {
            const form = formWithExpirations();

            const applying = form.toggleMaxSecurity();
            expect(form.isMaxSecurity()).toBe(false);

            await vi.runAllTimersAsync();
            await applying;

            expect(form.maxViews).toBe(1);
            expect(form.expiration).toBe('1h');
            expect(form.splitMode).toBe(true);
            expect(form.isMaxSecurity()).toBe(true);
        });

        it('restaure les réglages précédents au second clic', async () => {
            const form = formWithExpirations({ maxViews: 5, expiration: '7d', splitMode: false });

            form.toggleMaxSecurity();
            await vi.runAllTimersAsync();

            form.toggleMaxSecurity();

            expect(form.maxViews).toBe(5);
            expect(form.expiration).toBe('7d');
            expect(form.splitMode).toBe(false);
            expect(form.isMaxSecurity()).toBe(false);
        });

        it('ne se déclare plus active dès qu’un réglage est modifié à la main', async () => {
            const form = formWithExpirations();

            form.toggleMaxSecurity();
            await vi.runAllTimersAsync();
            form.maxViews = 3;

            expect(form.isMaxSecurity()).toBe(false);
        });
    });

    describe('écran de succès', () => {
        function successForm(overrides = {}) {
            return createForm({ shareUrl: 'https://host/s/tok#key', ...overrides });
        }

        it('affiche la date d’expiration renvoyée par le serveur dans la langue de la page', () => {
            document.documentElement.lang = 'fr';
            const form = successForm({ expireAt: '2026-12-10T14:30:00+00:00' });

            expect(form.expireAtLabel()).toBe(new Date('2026-12-10T14:30:00+00:00').toLocaleString('fr', { dateStyle: 'medium', timeStyle: 'short' }));

            document.documentElement.removeAttribute('lang');
        });

        it('ne montre pas de date si le serveur n’en renvoie pas', () => {
            expect(successForm({ expireAt: null }).expireAtLabel()).toBeNull();
            expect(successForm({ expireAt: 'pas une date' }).expireAtLabel()).toBeNull();
        });

        it('garde la date d’expiration reçue à la création', async () => {
            global.fetch = vi.fn(async () => jsonResponse({ token: 'tok_abcdef123456', expire_at: '2026-12-10T14:30:00+00:00' }));
            const form = createForm({ secret: 'hello' });

            await form.handleSubmit();

            expect(form.expireAt).toBe('2026-12-10T14:30:00+00:00');
        });

        it('demande confirmation avant d’effacer un lien jamais copié', () => {
            const form = successForm();

            form.requestReset();

            expect(form.resetArmed).toBe(true);
            expect(form.shareUrl).toBe('https://host/s/tok#key');

            form.requestReset();

            expect(form.shareUrl).toBeNull();
            expect(form.resetArmed).toBe(false);
        });

        it('efface directement un lien déjà copié', async () => {
            Object.defineProperty(navigator, 'clipboard', { value: { writeText: vi.fn(async () => {}) }, configurable: true });
            const form = successForm();

            await form.copyToClipboard();
            form.requestReset();

            expect(form.shareUrl).toBeNull();
        });

        it('signale l’échec de la copie et sélectionne le lien pour une copie à la main', async () => {
            Object.defineProperty(navigator, 'clipboard', { value: { writeText: vi.fn(async () => { throw new Error('denied'); }) }, configurable: true });
            document.body.innerHTML = '<input id="shareUrl" value="https://host/s/tok#key">';
            const input = document.getElementById('shareUrl');
            const select = vi.spyOn(input, 'select');
            const form = successForm();

            await form.copyToClipboard();

            expect(form.error).toBe('CLIPBOARD_FAILED');
            expect(form.linkShared).toBe(false);
            expect(select).toHaveBeenCalled();
        });

        it('retire l’erreur de copie une fois la copie réussie', async () => {
            Object.defineProperty(navigator, 'clipboard', { value: { writeText: vi.fn(async () => {}) }, configurable: true });
            const form = successForm({ error: 'CLIPBOARD_FAILED' });

            await form.copyToClipboard();

            expect(form.error).toBeNull();
        });
    });

    describe('erreur de phrase secrète', () => {
        it('rattache l’erreur de longueur au champ de la phrase secrète', async () => {
            const form = createForm({ secret: 'hello', passphrase: 'court' });

            await form.handleSubmit();

            expect(form.isPassphraseError()).toBe(true);
        });

        it('laisse les autres erreurs dans l’alerte du formulaire', () => {
            expect(createForm({ error: 'ENTER_SECRET' }).isPassphraseError()).toBe(false);
            expect(createForm({ error: null }).isPassphraseError()).toBe(false);
        });
    });

    describe('collage d’un fichier', () => {
        function pasteEvent({ files = [], types = [], target = document.body } = {}) {
            return {
                clipboardData: { files, types },
                target,
                preventDefault: vi.fn(),
            };
        }

        it('prend le fichier collé et bascule sur l’onglet Fichier', () => {
            const file = new File(['abc'], 'cle.pem');
            const form = createForm();
            const event = pasteEvent({ files: [file], types: ['Files'] });

            form.handlePaste(event);

            expect(form.mode).toBe('file');
            expect(form.file).toBe(file);
            expect(event.preventDefault).toHaveBeenCalled();
        });

        it('laisse un collage de texte dans le champ secret', () => {
            const form = createForm();
            const textarea = document.createElement('textarea');
            const event = pasteEvent({ files: [new File(['x'], 'img.png')], types: ['text/plain', 'Files'], target: textarea });

            form.handlePaste(event);

            expect(form.mode).toBe('text');
            expect(form.file).toBeNull();
            expect(event.preventDefault).not.toHaveBeenCalled();
        });

        it('ignore un collage sans fichier', () => {
            const form = createForm();
            const event = pasteEvent({ types: ['text/plain'] });

            form.handlePaste(event);

            expect(form.mode).toBe('text');
            expect(event.preventDefault).not.toHaveBeenCalled();
        });

        it('refuse un fichier collé trop gros', () => {
            const form = createForm();
            const big = { name: 'big.bin', size: MAX_FILE_SIZE + 1 };

            form.handlePaste(pasteEvent({ files: [big], types: ['Files'] }));

            expect(form.file).toBeNull();
            expect(form.error).toBe('FILE_TOO_LARGE');
        });

        it('ne touche à rien une fois le lien créé', () => {
            const form = createForm({ shareUrl: 'https://host/s/tok#key' });

            form.handlePaste(pasteEvent({ files: [new File(['x'], 'a.txt')], types: ['Files'] }));

            expect(form.file).toBeNull();
        });
    });

    describe('retrait du fichier', () => {
        it('vide aussi le sélecteur pour pouvoir reprendre le même fichier', () => {
            document.body.innerHTML = '<input id="fileInput" type="file">';
            const input = document.getElementById('fileInput');
            Object.defineProperty(input, 'value', { value: 'C:\\fakepath\\cle.pem', writable: true });
            const form = createForm({ mode: 'file', file: new File(['x'], 'cle.pem') });

            form.removeFile();

            expect(form.file).toBeNull();
            expect(input.value).toBe('');
        });
    });

    describe('onglets au clavier', () => {
        function keydown(key) {
            return { key, preventDefault: vi.fn() };
        }

        beforeEach(() => {
            document.body.innerHTML = '<button id="tab-text"></button><button id="tab-file"></button>';
        });

        afterEach(() => {
            document.documentElement.removeAttribute('dir');
        });

        it('passe à l’onglet suivant avec la flèche droite et lui donne le focus', () => {
            const form = createForm();
            const event = keydown('ArrowRight');

            form.handleTabKeydown(event);

            expect(form.mode).toBe('file');
            expect(document.activeElement.id).toBe('tab-file');
            expect(event.preventDefault).toHaveBeenCalled();
        });

        it('boucle et inverse les flèches en arabe', () => {
            document.documentElement.dir = 'rtl';
            const form = createForm();

            form.handleTabKeydown(keydown('ArrowLeft'));
            expect(form.mode).toBe('file');

            form.handleTabKeydown(keydown('ArrowLeft'));
            expect(form.mode).toBe('text');
        });

        it('va au premier et au dernier onglet avec Début et Fin', () => {
            const form = createForm();

            form.handleTabKeydown(keydown('End'));
            expect(form.mode).toBe('file');

            form.handleTabKeydown(keydown('Home'));
            expect(form.mode).toBe('text');
        });

        it('laisse passer les autres touches', () => {
            const form = createForm();
            const event = keydown('Tab');

            form.handleTabKeydown(event);

            expect(form.mode).toBe('text');
            expect(event.preventDefault).not.toHaveBeenCalled();
        });
    });

    describe('annonce des critères de la phrase secrète', () => {
        beforeEach(() => {
            vi.useFakeTimers();
        });

        afterEach(() => {
            vi.useRealTimers();
        });

        it('n’annonce rien pendant la saisie, puis résume une fois la saisie en pause', () => {
            const form = createForm({ passphrase: 'abc' });

            form.schedulePassphraseAnnouncement();
            vi.advanceTimersByTime(500);
            expect(form.passphraseAnnouncement).toBe('');

            form.passphrase = 'abcD';
            form.schedulePassphraseAnnouncement();
            vi.advanceTimersByTime(999);
            expect(form.passphraseAnnouncement).toBe('');

            vi.advanceTimersByTime(1);
            expect(form.passphraseAnnouncement).toBe('2/5 missing MIN, DIGIT, SPECIAL');
        });

        it('signale quand tous les critères sont remplis', () => {
            const form = createForm({ passphrase: 'Abcdefghij1!' });

            form.schedulePassphraseAnnouncement();
            vi.runAllTimers();

            expect(form.passphraseAnnouncement).toBe('ALL_MET');
        });

        it('se tait quand le champ est vidé', () => {
            const form = createForm({ passphrase: '' });

            form.schedulePassphraseAnnouncement();
            vi.runAllTimers();

            expect(form.passphraseAnnouncement).toBe('');
        });
    });
});
