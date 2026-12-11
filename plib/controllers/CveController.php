<?php

/**
 * CVE tab: shows what this server runs (OS, Plesk, components), how it maps to the uptimeify
 * CVE catalog and what the server monitor costs in quota slots. Nothing is created until the
 * admin clicks the button; afterwards the scheduled sync keeps the products up to date.
 */

declare(strict_types=1);

class CveController extends pm_Controller_Action
{
    public function init(): void
    {
        parent::init();

        $this->view->pageTitle = $this->lmsg('pageTitle', ['brand' => Modules_Uptimeify_Settings::getBrandName()]);

        $this->view->tabs = [
            ['title' => $this->lmsg('tabs.dashboard'), 'action' => 'index', 'controller' => 'index'],
            ['title' => $this->lmsg('tabs.filter'), 'action' => 'index', 'controller' => 'filter'],
            ['title' => $this->lmsg('tabs.cve'), 'action' => 'index', 'controller' => 'cve'],
            ['title' => $this->lmsg('tabs.settings'), 'action' => 'index', 'controller' => 'settings'],
        ];
    }

    public function indexAction(): void
    {
        if (!Modules_Uptimeify_Settings::hasApiToken() || !Modules_Uptimeify_Settings::isValidated()) {
            $this->_status->addMessage('info', $this->lmsg('dashboard.notConnected'));
            $this->_forward('index', 'settings');
            return;
        }

        $service   = Modules_Uptimeify_Sync_CveSyncService::create();
        $duplicate = Modules_Uptimeify_Settings::getCveDuplicateOf();
        $form      = new pm_Form_Simple();
        $form->addElement('hidden', 'shown');
        $form->addElement('hidden', 'allowDuplicate');

        if ($this->getRequest()->isPost() && $form->isValid($this->getRequest()->getPost())) {
            $this->confirm($service, (string) $form->getValue('shown'), $form->getValue('allowDuplicate') === '1');
            $this->_helper->json(['redirect' => pm_Context::getActionUrl('cve', 'index')]);
            return;
        }

        $this->view->customerSet       = Modules_Uptimeify_Settings::getCveServerCustomerPublicId() !== '';
        $this->view->monitorName       = Modules_Uptimeify_Sync_CveSyncService::monitorName();
        $this->view->needsConfirmation = Modules_Uptimeify_Settings::isCveConfirmationNeeded();
        $this->view->duplicateOf       = '';
        $this->view->suggestion        = null;
        $this->view->quota             = null;
        $this->view->loadError         = null;

        try {
            $suggestion = $service->suggestion();
            $this->view->suggestion = $suggestion;
            if ($suggestion['next'] !== [] && $suggestion['changed']) {
                $this->view->quota = $service->quotaPreview(count($suggestion['next']), $suggestion['monitorPublicId']);
            }
        } catch (Modules_Uptimeify_Api_Exception_ApiException $e) {
            $this->view->loadError = $e->getMessage();
        }

        $suggestion = $this->view->suggestion;
        $canSubmit  = is_array($suggestion) && $suggestion['products'] !== [] && $suggestion['changed']
            && ($suggestion['monitorPublicId'] !== '' || $this->view->customerSet);
        if ($canSubmit) {
            $retry = $suggestion['monitorPublicId'] === '' && $duplicate !== '';
            $this->view->duplicateOf = $retry ? $duplicate : '';
            $form->getElement('shown')->setValue(self::fingerprint($suggestion['next']));
            $form->getElement('allowDuplicate')->setValue($retry ? '1' : '');
            $form->addControlButtons([
                'cancelHidden' => true,
                'sendTitle'    => $this->lmsg($suggestion['monitorPublicId'] !== '' ? 'cve.applyNow' : ($retry ? 'cve.createAnyway' : 'cve.create')),
            ]);
        }
        $this->view->form = $canSubmit ? $form : null;
    }

    /**
     * @param list<array<string, string>> $products
     */
    private static function fingerprint(array $products): string
    {
        return sha1((string) json_encode($products));
    }

    /**
     * Create or update exactly what the admin saw: if the detected list changed since the page was
     * rendered, nothing is sent and the page is shown again.
     */
    private function confirm(Modules_Uptimeify_Sync_CveSyncService $service, string $shown, bool $allowDuplicate): void
    {
        try {
            if (!hash_equals(self::fingerprint($service->suggestion()['next']), $shown)) {
                $this->_status->addMessage('warning', $this->lmsg('cve.listChanged'));
                return;
            }
            if (Modules_Uptimeify_Settings::getCveServerMonitorPublicId() === '') {
                $service->createServerMonitor($allowDuplicate);
                $this->_status->addMessage('info', $this->lmsg('cve.created'));
                return;
            }
            $this->_status->addMessage('info', $this->lmsg('cve.result.' . $service->maintain(true)));
        } catch (Modules_Uptimeify_Api_Exception_ApiException $e) {
            $this->_status->addMessage('error', $e->getMessage());
        }
    }
}
