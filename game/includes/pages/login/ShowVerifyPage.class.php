<?php
require_once ROOT_PATH . 'includes/classes/security/AuthGate.class.php';
require_once ROOT_PATH . 'includes/classes/security/RegistrationService.class.php';

class ShowVerifyPage extends AbstractLoginPage
{
    public function __construct() { parent::__construct(); $this->setWindow('light'); }

    public function show(): void
    {
        global $LNG;
        $de=$LNG->getLanguage()==='de';
        $this->assign(['verifyCsrf'=>CsrfService::issue('verify'), 'verifyTitle'=>$de?'Konto aktivieren':'Activate account', 'verifyHint'=>$de?'Gib den 64-stelligen Bestätigungscode aus deiner E-Mail ein (24 Stunden gültig).':'Enter the 64-character confirmation code from your email (valid for 24 hours).']);
        $this->display('page.verify.default.tpl');
    }

    public function confirm(): void
    {
        global $LNG;
        $de=$LNG->getLanguage()==='de';
        $back=[['label'=>$de?'Zurück':'Back','url'=>'index.php?page=verify&uni='.(int)Universe::current()]];
        if (!CsrfService::checkPost('verify')) { $this->printMessage(AuthGate::text('csrf'),$back); }
        try {
            if (!RateLimiter::allow('register','',Session::getClientIp())) { $this->printMessage(AuthGate::text('limit'),$back); }
            $ok=RegistrationService::activate((int)Universe::current(),$_POST['code'] ?? null);
        } catch (Throwable $e) {
            error_log('[Activation] '.get_class($e));
            $this->printMessage(AuthGate::text('server'),$back);
            return;
        }
        if (!$ok) { $this->printMessage($de?'Code ungültig oder abgelaufen.':'Code invalid or expired.',$back); }
        $this->printMessage($de?'Konto aktiviert. Du kannst dich jetzt anmelden.':'Account activated. You can now sign in.',[['label'=>$de?'Anmelden':'Sign in','url'=>'index.php?uni='.(int)Universe::current()]]);
    }
}
