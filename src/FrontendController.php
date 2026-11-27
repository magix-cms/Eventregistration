<?php

declare(strict_types=1);

namespace Plugins\Eventregistration\src;

use App\Frontend\Controller\BaseController;
use Plugins\Eventregistration\db\EventFrontDb;
use Magepattern\Component\Security\CryptTool;
use Magepattern\Component\Tool\FormTool;
use Magepattern\Component\Tool\MailTool;
use Magepattern\Component\Tool\SmartyTool;
use Magepattern\Component\Tool\StringTool;
use Magepattern\Component\HTTP\Request;
use App\Component\Routing\UrlTool;

class FrontendController extends BaseController
{
    public static function renderForm(array $params = []): string
    {
        $idNews = (int)($params['id_news'] ?? 0);
        if ($idNews <= 0) {
            return '';
        }

        try {
            $view = SmartyTool::getInstance('front');
            $db = new EventFrontDb();

            $config = $db->getEventConfig($idNews);

            if (empty($config) || (int)$config['registration_enabled'] !== 1) {
                return '';
            }

            $maxParticipants = (int)$config['max_participants'];
            $currentRegistrations = $db->countRegistrations($idNews);

            $isFull = ($maxParticipants > 0 && $currentRegistrations >= $maxParticipants);
            $unlimitedLabel = (string)($view->getConfigVars('event_places_unlimited') ?: 'illimité');

            $template = ROOT_DIR . 'plugins' . DS . 'Eventregistration' . DS . 'views' . DS . 'front' . DS . 'form.tpl';

            if (!file_exists($template)) {
                return '';
            }

            return $view->fetch($template, [
                'event_id_news' => $idNews,
                'event_is_full' => $isFull,
                'event_places'  => ($maxParticipants > 0) ? max(0, $maxParticipants - $currentRegistrations) : $unlimitedLabel,
                'event_token'   => $view->getTemplateVars('hashtoken')
            ]);
        } catch (\Throwable $e) {
            return '';
        }
    }

    public function run(): void
    {
        SmartyTool::addTemplateDir('front', ROOT_DIR . 'plugins' . DS . 'Eventregistration' . DS . 'views' . DS . 'front');

        $action = strtolower((string)($_GET['action'] ?? ''));

        if ($action === 'registerfrontend' && Request::isMethod('POST')) {
            $this->processRegistration();
            return;
        }

        $this->jsonResponse(false, 'Erreur de routage : Action non reconnue.');
    }

    /**
     * Récupère une traduction déjà chargée par BaseController::initTranslations() avec fallback
     */
    private function getTrans(string $key, string $default): string
    {
        $val = $this->view->getConfigVars($key);
        return !empty($val) ? (string)$val : $default;
    }

    private function processRegistration(): void
    {
        if (ob_get_length()) {
            ob_clean();
        }

        $firstname = trim(FormTool::simpleClean((string)($_POST['firstname'] ?? '')));
        $lastname  = trim(FormTool::simpleClean((string)($_POST['lastname'] ?? '')));
        $email     = strtolower(trim(FormTool::simpleClean((string)($_POST['email'] ?? ''))));
        $phone     = trim(FormTool::simpleClean((string)($_POST['phone'] ?? '')));
        $idNews    = (int)($_POST['id_news'] ?? 0);

        if ($firstname === '' || $lastname === '' || $email === '') {
            $this->jsonResponse(false, $this->getTrans('event_error_empty_fields', 'Veuillez remplir tous les champs obligatoires.'));
        }

        if (!StringTool::isMail($email)) {
            $this->jsonResponse(false, $this->getTrans('event_error_invalid_email', 'Adresse e-mail invalide.'));
        }

        $isHuman = true;
        if (class_exists('\Plugins\GoogleRecaptcha\src\FrontendController')) {
            $recaptcha = new \Plugins\GoogleRecaptcha\src\FrontendController();
            $isHuman = $recaptcha->verify('event_registration');
        }

        if (!$isHuman) {
            $this->jsonResponse(false, $this->getTrans('event_error_recaptcha_failed', 'Erreur de sécurité : reCAPTCHA échoué.'));
        }

        if ($idNews <= 0) {
            $this->jsonResponse(false, $this->getTrans('event_error_not_found', 'Évènement introuvable.'));
        }

        $db = new EventFrontDb();
        $config = $db->getEventConfig($idNews);

        if (empty($config) || (int)$config['registration_enabled'] !== 1) {
            $this->jsonResponse(false, $this->getTrans('event_error_closed', 'Inscriptions fermées.'));
        }

        if ((int)$config['max_participants'] > 0) {
            $currentCount = $db->countRegistrations($idNews);
            if ($currentCount >= (int)$config['max_participants']) {
                $this->jsonResponse(false, $this->getTrans('event_error_full', 'Cet évènement est complet.'));
            }
        }

        if ($db->hasAlreadyRegistered($idNews, $email)) {
            $this->jsonResponse(false, $this->getTrans('event_error_already_registered', 'Cette adresse e-mail est déjà inscrite.'));
        }

        $insertData = [
            'id_news'   => $idNews,
            'firstname' => mb_substr($firstname, 0, 150, 'UTF-8'),
            'lastname'  => mb_substr($lastname, 0, 150, 'UTF-8'),
            'email'     => mb_substr($email, 0, 255, 'UTF-8'),
            'phone'     => mb_substr($phone, 0, 50, 'UTF-8')
        ];

        if (!$db->insertRegistration($insertData)) {
            $this->jsonResponse(false, $this->getTrans('event_error_technical', 'Erreur technique lors de l\'enregistrement.'));
        }

        $idLang   = (int)($this->currentLang['id_lang'] ?? 1);
        $isoLang  = strtolower((string)($this->currentLang['iso_lang'] ?? 'fr'));
        $newsInfo = $db->getNewsInfo($idNews, $idLang);

        $absoluteUrl = '';
        if (!empty($newsInfo['url_news'])) {
            $urlTool = new UrlTool();
            $dateNews = !empty($newsInfo['date_publish']) ? $newsInfo['date_publish'] : ($newsInfo['date_event_start'] ?? '');

            $relativeUrl = $urlTool->buildUrl([
                'type' => 'news',
                'id'   => $idNews,
                'url'  => $newsInfo['url_news'],
                'date' => $dateNews,
                'iso'  => $isoLang
            ]);

            $siteUrl = rtrim((string)$this->view->getTemplateVars('site_url'), '/');
            $absoluteUrl = $siteUrl . $relativeUrl;
        }

        $emailData = array_merge($insertData, [
            'news_name' => $newsInfo['name_news'] ?? 'Évènement #' . $idNews,
            'news_url'  => $absoluteUrl
        ]);

        try {
            $this->sendNotificationEmails($emailData);
        } catch (\Throwable $e) {
            $this->logger->log('Eventregistration mail error: ' . $e->getMessage(), 'error');
        }

        $remaining = $this->getTrans('event_places_unlimited', 'illimité');
        if ((int)$config['max_participants'] > 0) {
            $newCount = $db->countRegistrations($idNews);
            $remaining = max(0, (int)$config['max_participants'] - $newCount);
        }

        $this->jsonResponse(true, $this->getTrans('event_success_registered', 'Votre inscription a bien été confirmée !'), [
            'type'      => 'success',
            'remaining' => $remaining
        ]);
    }

    private function sendNotificationEmails(array $data): void
    {
        $isSmtp = isset($this->siteSettings['smtp_enabled']['value']) && (int)$this->siteSettings['smtp_enabled']['value'] === 1;
        $type = $isSmtp ? 'smtp' : 'mail';

        $rawPassword = (string)($this->siteSettings['set_password']['value'] ?? '');
        $smtpPassword = ($rawPassword !== '' && class_exists(CryptTool::class))
            ? CryptTool::decrypt($rawPassword)
            : $rawPassword;

        $options = [
            'setHost'       => $this->siteSettings['set_host']['value'] ?? '',
            'setPort'       => (int)($this->siteSettings['set_port']['value'] ?? 25),
            'setEncryption' => $this->siteSettings['set_encryption']['value'] ?? '',
            'setUsername'   => $this->siteSettings['set_username']['value'] ?? '',
            'setPassword'   => $smtpPassword,
        ];

        $mailer = new MailTool($type, $options);
        $siteEmail = (string)($this->siteSettings['mail_sender']['value'] ?? '');

        if ($siteEmail === '') {
            return;
        }

        // Assainissement strict des noms pour les en-têtes RFC 2822
        $safeFullName = trim(str_replace(['"', "\r", "\n", '<', '>'], '', $data['firstname'] . ' ' . $data['lastname']));
        $fromHeaderAdmin = $safeFullName !== '' ? '"' . $safeFullName . '" <' . $siteEmail . '>' : $siteEmail;

        // --- MAIL 1 : Notification à l'Administrateur ---
        $msgAdmin = [
            'title'   => $this->getTrans('event_email_admin_title', 'Nouvelle inscription !'),
            'intro'   => $this->getTrans('event_email_admin_intro', 'Une nouvelle personne vient de s\'inscrire.'),
            'subject' => $this->getTrans('event_email_admin_subject', 'Nouvelle inscription') . ' : ' . $data['news_name'],
            'details' => [
                $this->getTrans('event_email_label_event', 'Évènement') => $data['news_name'],
                $this->getTrans('event_email_label_link', 'Lien')       => !empty($data['news_url']) ? $data['news_url'] : 'N/A',
                $this->getTrans('event_email_label_fname', 'Prénom')    => $data['firstname'],
                $this->getTrans('event_email_label_lname', 'Nom')       => $data['lastname'],
                $this->getTrans('event_email_label_email', 'Email')     => $data['email'],
                $this->getTrans('event_email_label_phone', 'Téléphone') => !empty($data['phone']) ? $data['phone'] : 'N/A'
            ]
        ];

        $mailer->sendTemplate(
            'front',
            'emails/message.tpl',
            $msgAdmin,
            $msgAdmin['subject'],
            $fromHeaderAdmin,
            [$siteEmail => 'Administration'],
            [],
            $data['email']
        );

        // --- MAIL 2 : Confirmation au Visiteur ---
        $safeFirstnameHtml = htmlspecialchars($data['firstname'], ENT_QUOTES, 'UTF-8');
        $contentTpl = $this->getTrans('event_email_user_content', 'Bonjour %s, <br><br>Votre inscription est confirmée.');
        $content = str_replace('%s', $safeFirstnameHtml, $contentTpl);

        $msgUser = [
            'title'   => $this->getTrans('event_email_user_title', 'Confirmation d\'inscription'),
            'subject' => $this->getTrans('event_email_user_subject', 'Votre participation est confirmée'),
            'content' => nl2br($content)
        ];

        $company = $this->view->getTemplateVars('company');
        $rawSenderName = is_array($company) && !empty($company['name']) ? (string)$company['name'] : 'Service Web';
        $safeSenderName = trim(str_replace(['"', "\r", "\n", '<', '>'], '', $rawSenderName));
        $fromHeaderUser = $safeSenderName !== '' ? '"' . $safeSenderName . '" <' . $siteEmail . '>' : $siteEmail;

        $recipientLabel = $safeFullName !== '' ? $safeFullName : $data['email'];

        $mailer->sendTemplate(
            'front',
            'emails/message.tpl',
            $msgUser,
            $msgUser['subject'],
            $fromHeaderUser,
            [$data['email'] => $recipientLabel]
        );
    }
}