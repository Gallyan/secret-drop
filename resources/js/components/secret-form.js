import { t, formatFileSize, buildCipherMeta, copyText } from '../utils.js';

const MAX_FILE_SIZE = 10 * 1024 * 1024; // 10 MB
const PASSPHRASE_ANNOUNCEMENT_DELAY = 1000;
// Limite exprimée en caractères, comme le compteur affiché sous le champ : parler
// d'octets n'a pas de sens pour l'utilisateur. Pire cas côté serveur : 50 000
// caractères à 3 octets en UTF-8 (150 000 octets) + 16 octets de tag AES-GCM par
// couche (deux avec passphrase), encodés en base64url, soit ~200 044 caractères ;
// le serveur plafonne le chiffré encodé à 210 000 caractères.
const MAX_TEXT_CHARS = 50000;
const MIN_PASSPHRASE_LENGTH = 12;

export default () => ({
        // Mode: 'text' or 'file'
        mode: 'text',

        // Text mode
        secret: '',

        // File mode
        file: null,
        isDragging: false,

        // Common options
        expiration: '7d',
        maxViews: null,
        passphrase: '',
        showPassphrase: false,
        showAdvanced: false,
        creatorEmail: '',
        splitMode: false,

        // State
        isSubmitting: false,
        error: null,
        shareUrl: null,
        shareKey: null,
        passphraseUsed: false,
        copied: false,
        keyCopied: false,
        expireAt: null,
        linkShared: false,
        resetArmed: false,
        showQrCode: false,
        qrCodeDataUrl: null,
        qrKeyDataUrl: null,
        maxSecuritySnapshot: null,
        passphraseAnnouncement: '',
        passphraseAnnouncementTimer: null,

        init() {
            this.$watch('secret', () => this.clearMissingContentError());
            this.$watch('file', () => this.clearMissingContentError());
            this.$watch('passphrase', () => {
                if (this.isPassphraseError() && !this.isPassphraseTooShort()) {
                    this.error = null;
                }

                this.schedulePassphraseAnnouncement();
            });
        },

        getPassphraseStrength() {
            const passphrase = this.trimmedPassphrase();
            if (!passphrase) return 0;

            let score = 0;
            const len = passphrase.length;

            // Length scoring (main factor)
            if (len >= 6) score += 15;
            if (len >= 8) score += 15;
            if (len >= MIN_PASSPHRASE_LENGTH) score += 20;
            if (len >= 16) score += 20;

            // Character variety
            if (/[a-z]/.test(passphrase)) score += 8;
            if (/[A-Z]/.test(passphrase)) score += 8;
            if (/[0-9]/.test(passphrase)) score += 7;
            if (/[^a-zA-Z0-9]/.test(passphrase)) score += 7;

            return Math.min(100, score);
        },

        /** Phrase secrète telle qu'elle sera utilisée pour le chiffrement : tous les contrôles s'appuient dessus. */
        trimmedPassphrase() {
            return (this.passphrase || '').trim();
        },

        hasMinLength() {
            return this.trimmedPassphrase().length >= MIN_PASSPHRASE_LENGTH;
        },

        /** Une phrase secrète vide est permise (pas de phrase secrète), une trop courte non. */
        isPassphraseTooShort() {
            const length = this.trimmedPassphrase().length;

            return length > 0 && length < MIN_PASSPHRASE_LENGTH;
        },

        revealPassphraseCriteria() {
            this.showAdvanced = true;
            this.focusAfterShow('passphraseInput');
        },

        /** The passphrase error belongs under its field, not in the form-wide alert. */
        isPassphraseError() {
            return this.error !== null && this.error === t('crypto_passphrase_too_short');
        },

        /** Longueur affichée par le compteur : unités de code UTF-16, comme String.length. */
        secretLength() {
            return this.secret.length;
        },

        /** Compteur affiché sous le champ, dans le format « 12 345 / 50 000 ». */
        secretCounterLabel() {
            const locale = document.documentElement.lang || undefined;

            return `${this.secretLength().toLocaleString(locale)} / ${MAX_TEXT_CHARS.toLocaleString(locale)}`;
        },

        isSecretTooLong() {
            return this.secretLength() > MAX_TEXT_CHARS;
        },

        hasLowercase() {
            return /[a-z]/.test(this.trimmedPassphrase());
        },

        hasUppercase() {
            return /[A-Z]/.test(this.trimmedPassphrase());
        },

        hasDigit() {
            return /[0-9]/.test(this.trimmedPassphrase());
        },

        hasSpecial() {
            return /[^a-zA-Z0-9]/.test(this.trimmedPassphrase());
        },

        getPassphraseStrengthClass() {
            const strength = this.getPassphraseStrength();

            // Width classes
            let widthClass;
            if (strength <= 0) widthClass = 'w-0';
            else if (strength <= 10) widthClass = 'w-1/12';
            else if (strength <= 20) widthClass = 'w-2/12';
            else if (strength <= 30) widthClass = 'w-3/12';
            else if (strength <= 40) widthClass = 'w-4/12';
            else if (strength <= 50) widthClass = 'w-5/12';
            else if (strength <= 60) widthClass = 'w-6/12';
            else if (strength <= 70) widthClass = 'w-7/12';
            else if (strength <= 80) widthClass = 'w-8/12';
            else if (strength <= 90) widthClass = 'w-9/12';
            else widthClass = 'w-full';

            // Color classes
            let colorClass;
            if (strength < 25) colorClass = 'bg-red-500';
            else if (strength < 50) colorClass = 'bg-orange-500';
            else if (strength < 75) colorClass = 'bg-yellow-500';
            else colorClass = 'bg-green-500';

            return `${widthClass} ${colorClass}`;
        },

        // Proof-of-Work state
        powRequired: false,
        powSolving: false,
        powToken: null,
        powNonce: null,
        pendingEncrypted: null,
        pendingPassphrase: null,

        setMode(newMode) {
            this.mode = newMode;
            this.error = null;
        },

        setModeText() {
            this.setMode('text');
        },

        setModeFile() {
            this.setMode('file');
        },

        /**
         * Screen readers hear the criteria once typing pauses, not on every keystroke.
         * The region is emptied first so the same sentence is read again after a change.
         */
        schedulePassphraseAnnouncement() {
            clearTimeout(this.passphraseAnnouncementTimer);
            this.passphraseAnnouncement = '';

            if (!this.trimmedPassphrase()) {
                return;
            }

            this.passphraseAnnouncementTimer = setTimeout(() => {
                this.passphraseAnnouncement = this.passphraseCriteriaSummary();
            }, PASSPHRASE_ANNOUNCEMENT_DELAY);
        },

        passphraseCriteriaSummary() {
            const criteria = [
                ['passphrase_min_length', this.hasMinLength()],
                ['passphrase_lowercase', this.hasLowercase()],
                ['passphrase_uppercase', this.hasUppercase()],
                ['passphrase_digit', this.hasDigit()],
                ['passphrase_special', this.hasSpecial()],
            ];
            const missing = criteria.filter(([, met]) => !met).map(([key]) => t(key));

            if (missing.length === 0) {
                return t('passphrase_criteria_all');
            }

            return t('passphrase_criteria_status')
                .replace(':met', String(criteria.length - missing.length))
                .replace(':total', String(criteria.length))
                .replace(':missing', missing.join(', '));
        },

        /** ARIA tabs pattern: arrows, Home and End move between the two tabs and select them. */
        handleTabKeydown(event) {
            const modes = ['text', 'file'];
            const isRtl = document.documentElement.dir === 'rtl';
            const step = { ArrowRight: isRtl ? -1 : 1, ArrowLeft: isRtl ? 1 : -1 }[event.key];
            let next = null;

            if (step) {
                next = modes[(modes.indexOf(this.mode) + step + modes.length) % modes.length];
            }

            if (event.key === 'Home') {
                next = modes[0];
            }

            if (event.key === 'End') {
                next = modes[modes.length - 1];
            }

            if (!next) {
                return;
            }

            event.preventDefault();
            this.setMode(next);
            document.getElementById(`tab-${next}`)?.focus();
        },

        fileName() {
            return this.file ? this.file.name : '';
        },

        fileSizeFormatted() {
            return this.file ? this.formatFileSize(this.file.size) : '';
        },

        handleFileDrop(event) {
            this.isDragging = false;
            const files = event.dataTransfer?.files;
            if (files?.length > 0) {
                this.selectFile(files[0]);
            }
        },

        handleFileSelect(event) {
            const files = event.target?.files;
            if (files?.length > 0) {
                this.selectFile(files[0]);
            }
        },

        /**
         * A file pasted from the clipboard goes to the file tab. A paste that also carries
         * text, aimed at a text field, stays an ordinary text paste.
         */
        handlePaste(event) {
            const file = event.clipboardData?.files?.[0];

            if (!file || this.shareUrl) {
                return;
            }

            const hasText = event.clipboardData.types?.includes('text/plain');
            const target = event.target;
            const isTextField = target?.tagName === 'INPUT' || target?.tagName === 'TEXTAREA';

            if (this.mode !== 'file' && hasText && isTextField) {
                return;
            }

            event.preventDefault();
            this.setMode('file');
            this.selectFile(file);
        },

        selectFile(file) {
            if (file.size > MAX_FILE_SIZE) {
                this.error = t('file_too_large');
                return;
            }
            this.file = file;
            this.error = null;
        },

        removeFile() {
            this.file = null;

            // Choosing the same file again must still fire a change event
            const input = document.getElementById('fileInput');
            if (input) {
                input.value = '';
            }
        },

        formatFileSize,

        async handleSubmit() {
            this.error = null;

            if (this.isContentMissing()) {
                this.error = this.missingContentError();
                this.focusAfterShow('secretInput');
                return;
            }

            if (this.isPassphraseTooShort()) {
                this.error = t('crypto_passphrase_too_short');
                this.revealPassphraseCriteria();
                return;
            }

            this.isSubmitting = true;

            try {
                if (!window.SecretCrypto?.isCryptoAvailable()) {
                    throw new Error(t('crypto_not_supported'));
                }

                const passphrase = this.trimmedPassphrase() || null;

                if (this.mode === 'text') {
                    await this.submitText(passphrase);
                } else {
                    await this.submitFile(passphrase);
                }
            } catch (e) {
                this.error = e.message || t('crypto_creation_error');
            } finally {
                this.isSubmitting = false;
            }
        },

        async submitText(passphrase) {
            if (!this.secret.trim()) {
                throw new Error(t('crypto_enter_secret'));
            }

            if (this.isSecretTooLong()) {
                throw new Error(t('text_too_large'));
            }

            const encrypted = await window.SecretCrypto.encryptSecret(this.secret, passphrase);
            const cipherMeta = buildCipherMeta(encrypted);
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

            const payload = {
                type: 'text',
                ciphertext: encrypted.ciphertext,
                cipher_meta: cipherMeta,
                expiration: this.expiration,
                max_views: this.maxViews || null,
                creator_email: this.creatorEmail?.trim() || null,
                split_mode: this.splitMode
            };

            // Add PoW if solved
            if (this.powToken && this.powNonce) {
                payload.pow_token = this.powToken;
                payload.pow_nonce = this.powNonce;
            }

            const response = await fetch('/api/secrets', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify(payload)
            });

            const data = await response.json();

            if (!response.ok) {
                if (this.handlePowChallenge(response, data, encrypted, passphrase)) {
                    return;
                }
                throw new Error(data.message || t('crypto_creation_error'));
            }

            this.clearPow();
            this.buildShareUrl(data.token, encrypted.keyMaterial, !!passphrase, data.expire_at);
        },

        async submitFile(passphrase) {
            if (!this.file) {
                throw new Error(t('crypto_select_file'));
            }

            const encrypted = await window.SecretCrypto.encryptFile(this.file, passphrase);
            const cipherMeta = buildCipherMeta(encrypted);
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

            // Create FormData for multipart upload
            // Note: filename, mime, size are NOT sent - they're encrypted in the file payload
            const formData = new FormData();
            formData.append('type', 'file');
            formData.append('encrypted_file', encrypted.encryptedBlob, 'encrypted');
            formData.append('cipher_meta', JSON.stringify(cipherMeta));
            formData.append('expiration', this.expiration);
            if (this.maxViews) {
                formData.append('max_views', this.maxViews.toString());
            }
            if (this.creatorEmail?.trim()) {
                formData.append('creator_email', this.creatorEmail.trim());
            }
            if (this.splitMode) {
                formData.append('split_mode', '1');
            }

            // Add PoW if solved
            if (this.powToken && this.powNonce) {
                formData.append('pow_token', this.powToken);
                formData.append('pow_nonce', this.powNonce);
            }

            const response = await fetch('/api/secrets', {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: formData
            });

            const data = await response.json();

            if (!response.ok) {
                if (this.handlePowChallenge(response, data, encrypted, passphrase)) {
                    return;
                }
                throw new Error(data.message || t('crypto_creation_error'));
            }

            this.clearPow();
            this.buildShareUrl(data.token, encrypted.keyMaterial, !!passphrase, data.expire_at);
        },

        buildShareUrl(token, keyMaterial, hasPassphrase, expireAt = null) {
            const keyFragment = window.SecretCrypto.buildKeyFragment(keyMaterial);

            if (this.splitMode) {
                this.shareUrl = `${window.location.origin}/s/${token}`;
                this.shareKey = keyFragment;
            } else {
                this.shareUrl = `${window.location.origin}/s/${token}#${keyFragment}`;
                this.shareKey = null;
            }

            this.passphraseUsed = hasPassphrase;
            this.expireAt = expireAt;
            this.focusAfterShow('successHeading');
        },

        /** Expiry date and time in the page language and the visitor's time zone, or null if unknown. */
        expireAtLabel() {
            const date = this.expireAt ? new Date(this.expireAt) : null;

            if (!date || Number.isNaN(date.getTime())) {
                return null;
            }

            return date.toLocaleString(document.documentElement.lang || undefined, {
                dateStyle: 'medium',
                timeStyle: 'short',
            });
        },

        /** The link or key left the page: copied, or shown or saved as a QR code. */
        markLinkShared() {
            this.linkShared = true;
            this.resetArmed = false;
        },

        /** Leaving the success state loses the key for good, so an unshared link asks first. */
        requestReset() {
            if (!this.linkShared && !this.resetArmed) {
                this.resetArmed = true;

                return;
            }

            this.reset();
        },

        handlePowChallenge(response, data, encrypted, passphrase) {
            if (response.status === 429 && data.pow_required) {
                this.powRequired = true;
                this.powSolving = true;
                this.powToken = data.pow_token;
                this.pendingEncrypted = encrypted;
                this.pendingPassphrase = passphrase;

                this.solvePowAndResubmit(data.pow_challenge, data.pow_difficulty);
                return true;
            }

            return false;
        },

        async copyToClipboard() {
            try {
                await copyText(this.shareUrl);
                this.copied = true;
                this.error = null;
                this.markLinkShared();
                setTimeout(() => this.copied = false, 2000);
            } catch {
                this.error = t('crypto_clipboard_failed');
                document.getElementById(this.shareKey ? 'shareUrlSplit' : 'shareUrl')?.select();
            }
        },

        async copyKeyToClipboard() {
            try {
                await copyText(this.shareKey);
                this.keyCopied = true;
                this.error = null;
                this.markLinkShared();
                setTimeout(() => this.keyCopied = false, 2000);
            } catch {
                this.error = t('crypto_clipboard_failed');
                document.getElementById('shareKey')?.select();
            }
        },

        async toggleQrCode() {
            if (this.showQrCode) {
                this.showQrCode = false;
                return;
            }

            if (!this.qrCodeDataUrl) {
                try {
                    this.qrCodeDataUrl = await this.renderQrCode(this.shareUrl);

                    if (this.shareKey) {
                        this.qrKeyDataUrl = await this.renderQrCode(this.shareKey);
                    }
                } catch {
                    this.qrCodeDataUrl = null;
                    this.qrKeyDataUrl = null;
                    this.error = t('qr_generation_failed');
                    return;
                }
            }

            this.error = null;
            this.showQrCode = true;
            this.markLinkShared();
        },

        async renderQrCode(content) {
            const { default: QRCode } = await import('qrcode');

            return QRCode.toDataURL(content, {
                width: 256,
                margin: 2,
                color: {
                    dark: '#1e1b4b',
                    light: '#ffffff'
                },
                errorCorrectionLevel: 'M'
            });
        },

        downloadQrCode() {
            this.downloadDataUrl(this.qrCodeDataUrl, this.shareKey ? 'secret-drop-link-qrcode.png' : 'secret-drop-qrcode.png');
        },

        downloadQrKey() {
            this.downloadDataUrl(this.qrKeyDataUrl, 'secret-drop-key-qrcode.png');
        },

        downloadDataUrl(dataUrl, filename) {
            if (!dataUrl) {
                return;
            }

            const link = document.createElement('a');
            link.download = filename;
            link.href = dataUrl;
            link.click();
        },

        clearPow() {
            this.powRequired = false;
            this.powSolving = false;
            this.powToken = null;
            this.powNonce = null;
            this.pendingEncrypted = null;
            this.pendingPassphrase = null;
        },

        async solvePowAndResubmit(challenge, difficulty) {
            try {
                this.powNonce = await window.solvePow(challenge, difficulty);
                this.powSolving = false;
                this.isSubmitting = true;

                if (this.mode === 'text') {
                    await this.submitText(this.pendingPassphrase);
                } else {
                    await this.submitFile(this.pendingPassphrase);
                }
            } catch (e) {
                this.powSolving = false;
                this.error = e.message === 'pow_timeout' ? t('pow_timeout') : t('pow_failed');
            } finally {
                this.isSubmitting = false;
            }
        },

        reset() {
            this.mode = 'text';
            this.secret = '';
            this.file = null;
            this.expiration = '7d';
            this.maxViews = null;
            this.passphrase = '';
            this.creatorEmail = '';
            this.splitMode = false;
            this.showAdvanced = false;
            this.shareUrl = null;
            this.shareKey = null;
            this.passphraseUsed = false;
            this.error = null;
            this.showQrCode = false;
            this.qrCodeDataUrl = null;
            this.qrKeyDataUrl = null;
            this.maxSecuritySnapshot = null;
            this.expireAt = null;
            this.linkShared = false;
            this.resetArmed = false;
            this.clearPow();
            this.focusAfterShow('secretInput');
        },

        /**
         * Alpine révèle un bloc x-show à l'image suivante (requestAnimationFrame, ou setTimeout
         * si l'onglet est caché), après $nextTick : le focus doit attendre ce même tour.
         */
        focusAfterShow(refName) {
            this.$nextTick(() => {
                const schedule = document.visibilityState === 'visible' ? requestAnimationFrame : setTimeout;

                schedule(() => this.$refs?.[refName]?.focus());
            });
        },

        isContentMissing() {
            return this.mode === 'text'
                ? !this.secret.trim()
                : this.file === null;
        },

        missingContentError() {
            return this.mode === 'text'
                ? t('crypto_enter_secret')
                : t('crypto_select_file');
        },

        clearMissingContentError() {
            if (this.error === t('crypto_enter_secret') || this.error === t('crypto_select_file')) {
                this.error = null;
            }
        },

        shortestExpiration() {
            const firstOption = this.$el.querySelector('select[x-model="expiration"] option');

            return firstOption ? firstOption.value : '1h';
        },

        isMaxSecurity() {
            return this.maxViews === 1
                && this.expiration === this.shortestExpiration()
                && this.splitMode;
        },

        toggleMaxSecurity() {
            if (this.isMaxSecurity()) {
                this.undoMaxSecurity();
                return;
            }

            this.applyMaxSecurity();
        },

        undoMaxSecurity() {
            const previous = this.maxSecuritySnapshot ?? { maxViews: null, expiration: '7d', splitMode: false };

            this.maxViews = previous.maxViews;
            this.expiration = previous.expiration;
            this.splitMode = previous.splitMode;
            this.maxSecuritySnapshot = null;
        },

        async applyMaxSecurity() {
            const delay = (ms) => new Promise(resolve => setTimeout(resolve, ms));

            this.maxSecuritySnapshot = {
                maxViews: this.maxViews,
                expiration: this.expiration,
                splitMode: this.splitMode,
            };

            // Step 1: Set max views to 1
            this.maxViews = 1;
            await delay(150);

            // Step 2: Set shortest expiration
            this.expiration = this.shortestExpiration();
            await delay(150);

            // Step 3: Open advanced options
            this.showAdvanced = true;
            await delay(200);

            // Step 4: Enable split mode
            this.splitMode = true;
            await delay(100);

            // Step 5: Focus on the appropriate field
            this.$nextTick(() => {
                if (!this.isContentMissing()) {
                    document.getElementById('passphrase')?.focus();
                } else {
                    document.getElementById('secret')?.focus();
                }
            });
        },

        encryptingButtonText() {
            return this.mode === 'file' ? t('btn_encrypting_upload') : t('btn_encrypting');
        },

        passphraseAriaLabel() {
            return this.showPassphrase ? t('a11y_hide_passphrase') : t('a11y_show_passphrase');
        }
});
