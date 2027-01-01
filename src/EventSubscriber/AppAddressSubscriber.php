<?php

namespace App\EventSubscriber;

use App\Service\AppAddress;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** Retient l'adresse utilisée par l'utilisateur connecté (boutons des mails, cf. AppAddress). */
final class AppAddressSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly AppAddress $address, private readonly Security $security)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::CONTROLLER => 'onController'];
    }

    public function onController(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->isMethod('GET') || $request->isXmlHttpRequest() || $request->headers->has('X-Live')
            || $this->security->getUser() === null) {
            return;
        }
        $this->address->remember($request->getSchemeAndHttpHost() . $request->getBasePath());
    }
}
