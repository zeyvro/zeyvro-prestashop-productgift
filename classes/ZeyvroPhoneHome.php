<?php
/**
 * Zeyvro PrestaShop Module
 *
 * @author    Zeyvro <admin@zeyvro.com>
 * @copyright 2026 Zeyvro
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/*
 * ZeyvroPhoneHome — dos listas (Alex, 2026-12-12, tarea #670).
 *
 * Canon en modulos-prestashop/_shared/; se copia tal cual en classes/ de cada módulo (no en los de Addons).
 * - Lista 1, aviso técnico: al instalar o actualizar, sendInstallNotice() manda a zeyvro.com SOLO el dominio,
 *   la versión del módulo y las de PrestaShop y PHP. Sin correo ni nombre de tienda. Interés legítimo,
 *   solo estadística. Nunca hace fallar la instalación; no avisa desde dominios locales o de pruebas.
 * - Lista 2, con permiso: el correo y la tienda solo se envían si el comerciante marca la casilla y guarda.
 * - Al marcar: POST a zeyvro.com con dominio, nombre de tienda, correo, versión del módulo,
 *   PrestaShop, PHP e idioma, más un token aleatorio de esta instalación. zeyvro.com manda un
 *   correo de confirmación (doble opt-in) y solo guarda la suscripción cuando se confirma.
 * - Al desmarcar: DELETE con el mismo token; el servidor borra el registro.
 * - Sin firma ni clave: el mismo código sirve para el ZIP de GitHub y el de zeyvro.com.
 * - Sin red: guarda el estado y reintenta como mucho una vez por hora al abrir la configuración.
 * - No toca la función del módulo ni se engancha a ningún hook.
 */
if (!class_exists('ZeyvroPhoneHome', false)) {
    class ZeyvroPhoneHome
    {
        public const ENDPOINT = 'https://zeyvro.com/wp-json/zeyvro/v1/instalacion';
        public const PRIVACY_ES = 'https://zeyvro.com/politica-de-privacidad/';
        public const PRIVACY_EN = 'https://zeyvro.com/en/privacy-policy/';
        public const SUBMIT = 'submitZeyvroPhoneHome';
        public const RETRY_SECONDS = 3600;
        public const SRC = 'zeyvrophonehome';

        /** @var Module */
        private $module;

        /** @var string */
        private $prefix;

        /** @var Context|null */
        private $context;

        /**
         * @param Module $module
         * @param Context|null $context contexto de PrestaShop del que llama ($this->context)
         */
        public function __construct($module, $context = null)
        {
            $this->module = $module;
            $this->context = $context;
            $this->prefix = 'ZVPH_' . strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', (string) $module->name)) . '_';
        }

        private function cfg($key)
        {
            return Configuration::getGlobalValue($this->prefix . $key);
        }

        private function setCfg($key, $value)
        {
            Configuration::updateGlobalValue($this->prefix . $key, $value);
        }

        private function delCfg($key)
        {
            Configuration::deleteByName($this->prefix . $key);
        }

        private function l($s)
        {
            return $this->module->l($s, self::SRC);
        }

        /**
         * Procesa el formulario (si se envió) y los reintentos pendientes.
         *
         * @param bool $canEdit el empleado tiene permiso de editar
         *
         * @return array{confirmations: string[], errors: string[]}
         */
        public function process($canEdit = true)
        {
            $out = ['confirmations' => [], 'errors' => []];

            if (Tools::isSubmit(self::SUBMIT)) {
                if (!$canEdit) {
                    $out['errors'][] = $this->l('You do not have permission to edit this.');

                    return $out;
                }
                $consent = (int) Tools::getValue('zvph_consent') === 1;
                $email = trim((string) Tools::getValue('zvph_email'));

                if ($consent) {
                    if (!Validate::isEmail($email)) {
                        $out['errors'][] = $this->l('Please enter a valid email address.');

                        return $out;
                    }
                    if (!$this->cfg('TOKEN')) {
                        $this->setCfg('TOKEN', bin2hex(random_bytes(32)));
                    }
                    $this->setCfg('CONSENT', 1);
                    $this->setCfg('EMAIL', $email);
                    $this->setCfg('SENT', 0);
                    $this->setCfg('REVOKE_PENDING', 0);
                    if ($this->send('POST')) {
                        $this->setCfg('SENT', 1);
                        $out['confirmations'][] = $this->l('We have sent you an email to confirm the subscription.');
                    } else {
                        $this->setCfg('LAST_TRY', time());
                        $out['errors'][] = $this->l('Your choice was saved but zeyvro.com could not be reached. It will be retried automatically.');
                    }
                } else {
                    $hadToken = (bool) $this->cfg('TOKEN');
                    if (!$hadToken || $this->send('DELETE')) {
                        $this->clearAll();
                        $out['confirmations'][] = $this->l('Consent withdrawn. Your data has been deleted from zeyvro.com.');
                    } else {
                        $this->setCfg('CONSENT', 0);
                        $this->setCfg('REVOKE_PENDING', 1);
                        $this->setCfg('LAST_TRY', time());
                        $out['errors'][] = $this->l('Consent withdrawn. zeyvro.com could not be reached; the deletion will be retried automatically.');
                    }
                }

                return $out;
            }

            // Reintentos (como mucho uno por hora, solo al abrir la configuración del módulo).
            $due = (time() - (int) $this->cfg('LAST_TRY')) >= self::RETRY_SECONDS;
            if ($due && (int) $this->cfg('REVOKE_PENDING') === 1 && $this->cfg('TOKEN')) {
                if ($this->send('DELETE')) {
                    $this->clearAll();
                } else {
                    $this->setCfg('LAST_TRY', time());
                }
            } elseif ($due && (int) $this->cfg('CONSENT') === 1 && (int) $this->cfg('SENT') !== 1 && $this->cfg('TOKEN')) {
                if ($this->send('POST')) {
                    $this->setCfg('SENT', 1);
                } else {
                    $this->setCfg('LAST_TRY', time());
                }
            }

            return $out;
        }

        private function clearAll()
        {
            foreach (['CONSENT', 'EMAIL', 'TOKEN', 'SENT', 'REVOKE_PENDING', 'LAST_TRY'] as $k) {
                $this->delCfg($k);
            }
        }

        /**
         * Lista 1: aviso técnico de instalación o actualización. Solo dominio y versiones.
         * Espera como mucho 3 s y nunca hace fallar la instalación.
         *
         * @param string $event install o upgrade
         *
         * @return bool true si zeyvro.com respondió {ok:true}
         */
        public function sendInstallNotice($event = 'install')
        {
            try {
                if (!function_exists('curl_init')) {
                    return false;
                }
                $domain = strtolower((string) Tools::getShopDomainSsl());
                if (!self::isPublicDomain($domain)) {
                    return false;
                }
                $body = json_encode([
                    'accion' => 'aviso',
                    'evento' => $event === 'upgrade' ? 'upgrade' : 'install',
                    'modulo' => (string) $this->module->name,
                    'dominio' => $domain,
                    'version_modulo' => (string) $this->module->version,
                    'ps_version' => (string) _PS_VERSION_,
                    'php_version' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION,
                ]);
                $ch = curl_init($this->endpoint());
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $body,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 2,
                    CURLOPT_TIMEOUT => 3,
                    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                ]);
                $resp = curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                $json = is_string($resp) ? json_decode($resp, true) : null;

                return $code === 200 && is_array($json) && !empty($json['ok']);
            } catch (Throwable $e) {
                return false;
            }
        }

        /**
         * ¿Dominio público? Fuera: vacío, localhost, IPs, sin punto y los de pruebas (.test, .local, .localhost,
         * .example, .invalid). Así las pruebas en Docker no llenan la lista 1.
         *
         * @param string $domain
         *
         * @return bool
         */
        public static function isPublicDomain($domain)
        {
            $host = strtolower((string) preg_replace('/:\d+$/', '', (string) $domain));
            if ($host === '' || strpos($host, '.') === false || filter_var($host, FILTER_VALIDATE_IP)) {
                return false;
            }
            foreach (['.test', '.local', '.localhost', '.example', '.invalid', '.internal'] as $suffix) {
                if (substr($host, -strlen($suffix)) === $suffix) {
                    return false;
                }
            }

            return true;
        }

        private function endpoint()
        {
            return defined('ZEYVRO_PHONEHOME_URL') ? (string) ZEYVRO_PHONEHOME_URL : self::ENDPOINT;
        }

        private function payload($method)
        {
            $domain = strtolower((string) Tools::getShopDomainSsl());
            $data = [
                'modulo' => (string) $this->module->name,
                'dominio' => $domain,
                'token' => (string) $this->cfg('TOKEN'),
            ];
            if ($method === 'POST') {
                $lang = ($this->context && isset($this->context->language)) ? $this->context->language : null;
                $data += [
                    'version_modulo' => (string) $this->module->version,
                    'nombre_tienda' => (string) Configuration::get('PS_SHOP_NAME'),
                    'ps_version' => (string) _PS_VERSION_,
                    'php_version' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION,
                    'consentimiento' => 1,
                    'email' => (string) $this->cfg('EMAIL'),
                    'idioma' => $lang ? (string) $lang->iso_code : '',
                ];
            }

            return $data;
        }

        /**
         * @param string $method POST (alta) o DELETE (baja)
         *
         * @return bool true si el servidor respondió 200 {ok:true}
         */
        private function send($method)
        {
            if (!function_exists('curl_init')) {
                return false;
            }
            $body = json_encode($this->payload($method));

            $ch = curl_init($this->endpoint());
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                ],
            ]);
            $resp = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code !== 200 || !is_string($resp)) {
                return false;
            }
            $json = json_decode($resp, true);

            return is_array($json) && !empty($json['ok']);
        }

        /**
         * Panel del formulario (HTML escapado). Se envía a la misma URL (con su token de admin).
         */
        public function render()
        {
            $e = function ($s) {
                return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
            };
            $consent = (int) $this->cfg('CONSENT') === 1;
            $email = (string) $this->cfg('EMAIL');
            if ($email === '' && !$consent) {
                $email = (string) Configuration::get('PS_SHOP_EMAIL');
            }
            $iso = ($this->context && isset($this->context->language->iso_code)) ? $this->context->language->iso_code : 'en';
            $privacy = $iso === 'es' ? self::PRIVACY_ES : self::PRIVACY_EN;
            $id = 'zvph_' . $e($this->module->name);

            $h = '<form method="post" action="" class="defaultForm form-horizontal" id="' . $id . '_form">';
            $h .= '<div class="panel" id="' . $id . '">';
            $h .= '<div class="panel-heading"><i class="icon-envelope"></i> ' . $e($this->l('Product news by email')) . '</div>';
            $h .= '<div class="form-wrapper">';
            $h .= '<div class="form-group"><div class="col-lg-9 col-lg-offset-3"><div class="checkbox"><label for="' . $id . '_consent">';
            $h .= '<input type="checkbox" name="zvph_consent" id="' . $id . '_consent" value="1"' . ($consent ? ' checked="checked"' : '') . '> ';
            $h .= $e($this->l('Notify me by email about new versions and news')) . '</label></div></div></div>';
            $h .= '<div class="form-group"><label class="control-label col-lg-3" for="' . $id . '_email">' . $e($this->l('Email')) . '</label>';
            $h .= '<div class="col-lg-6"><input type="email" name="zvph_email" id="' . $id . '_email" value="' . $e($email) . '" maxlength="190"></div></div>';
            $h .= '<div class="form-group"><div class="col-lg-9 col-lg-offset-3"><p class="help-block">';
            $h .= $e($this->l('When the module is installed or updated, it sends to zeyvro.com your shop domain, the module version and your PrestaShop and PHP versions, to know where our modules are used and which versions to support. No email or personal data is sent in this notice. If you tick this box and save, it also sends your shop name and this email, only to tell you about new versions and news of Zeyvro modules. Untick it and save at any time to withdraw consent and delete your email.'));
            $h .= '</p><p class="help-block">' . $e($this->l('Controller: Zeyvro (zeyvro.com). Install notice: legitimate interest (GDPR art. 6.1.f); you can object by writing to admin@zeyvro.com. Email: your consent (GDPR art. 6.1.a). More information and your rights in the')) . ' ';
            $h .= '<a href="' . $e($privacy) . '" target="_blank" rel="noopener noreferrer">' . $e($this->l('Privacy policy')) . '</a>.</p>';
            if ($consent && (int) $this->cfg('SENT') === 1) {
                $h .= '<p class="help-block"><strong>' . $e($this->l('Subscribed with:')) . '</strong> ' . $e($email) . '</p>';
            }
            $h .= '</div></div></div>';
            $h .= '<div class="panel-footer"><button type="submit" name="' . self::SUBMIT . '" value="1" class="btn btn-default pull-right"><i class="process-icon-save"></i> ' . $e($this->l('Save')) . '</button></div>';
            $h .= '</div></form>';

            return $h;
        }

        /**
         * Cadenas en inglés (fuente) para generar translations/es.php.
         */
        public static function strings()
        {
            return [
                'You do not have permission to edit this.',
                'Please enter a valid email address.',
                'We have sent you an email to confirm the subscription.',
                'Your choice was saved but zeyvro.com could not be reached. It will be retried automatically.',
                'Consent withdrawn. Your data has been deleted from zeyvro.com.',
                'Consent withdrawn. zeyvro.com could not be reached; the deletion will be retried automatically.',
                'Product news by email',
                'Notify me by email about new versions and news',
                'Email',
                'When the module is installed or updated, it sends to zeyvro.com your shop domain, the module version and your PrestaShop and PHP versions, to know where our modules are used and which versions to support. No email or personal data is sent in this notice. If you tick this box and save, it also sends your shop name and this email, only to tell you about new versions and news of Zeyvro modules. Untick it and save at any time to withdraw consent and delete your email.',
                'Controller: Zeyvro (zeyvro.com). Install notice: legitimate interest (GDPR art. 6.1.f); you can object by writing to admin@zeyvro.com. Email: your consent (GDPR art. 6.1.a). More information and your rights in the',
                'Privacy policy',
                'Subscribed with:',
                'Save',
            ];
        }
    }
}
