<?php

namespace Wexample\SymfonyAiConversation\Service\FormProcessor;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Service\Attribute\Required;
use Wexample\SymfonyAiConversation\Entity\AgentConversation;
use Wexample\SymfonyForms\Service\FormProcessor\AbstractFormProcessor;
use Wexample\SymfonyHelpers\Voter\AbstractEntityVoter;

/**
 * Saves an edited session, and knows only one place to save it: the database.
 *
 * That is enough where the row is the record. It is not where the session was
 * read from somewhere else — a file, an API — since the next read would put
 * the old name back; such an application replaces this service by a subclass
 * of it, overriding `save()` alone.
 */
class SessionFormProcessor extends AbstractFormProcessor
{
    private AuthorizationCheckerInterface $authorizationChecker;

    public function __construct(
        FormFactoryInterface $formFactory,
        RequestStack $requestStack,
        UrlGeneratorInterface $urlGenerator,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct($formFactory, $requestStack, $urlGenerator);
    }

    #[Required]
    public function setAuthorizationChecker(AuthorizationCheckerInterface $authorizationChecker): void
    {
        $this->authorizationChecker = $authorizationChecker;
    }

    /**
     * A session is its participants': the conversation's voter is asked
     * before the form is built, so that it is neither drawn nor saved for
     * anyone else — the page that shows it and the post that saves it both
     * come through here.
     */
    public function createForm(
        $data = null,
        array $options = []
    ): FormInterface {
        if ($data instanceof AgentConversation && ! $this->authorizationChecker->isGranted(AbstractEntityVoter::EDIT, $data)) {
            throw new AccessDeniedException('Access denied for this session.');
        }

        return parent::createForm($data, $options);
    }

    public function onValid(FormInterface $form): void
    {
        /** @var AgentConversation $session */
        $session = $form->getData();

        $this->save($session);

        $this->setSuccessAction(['type' => self::ACTION_DEFAULT]);
        $this->setNotification('@form::success.message');
    }

    /**
     * Where an edited session goes. The one thing an application changes here.
     */
    protected function save(AgentConversation $session): void
    {
        $this->entityManager->persist($session);
        $this->entityManager->flush();
    }
}
