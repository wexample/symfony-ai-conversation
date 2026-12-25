<?php

declare(strict_types=1);

namespace Wexample\SymfonyAiConversation\Tests\Unit\Service\FormProcessor;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Uid\Uuid;
use Wexample\SymfonyAiConversation\Entity\ClaudeConversation;
use Wexample\SymfonyAiConversation\Service\FormProcessor\SessionFormProcessor;
use Wexample\SymfonyHelpers\Voter\AbstractEntityVoter;

/**
 * A session is renamed by the people taking part in it, and by nobody else:
 * its form is neither drawn nor saved for another account.
 */
class SessionFormProcessorTest extends TestCase
{
    public function testAnothersSessionIsNotDrawn(): void
    {
        $session = $this->session('Ada and her agent');
        $asked = [];
        $processor = $this->processor(granted: false, saves: false, asked: $asked);

        try {
            $processor->createForm($session);
            $this->fail('The session of another was drawn.');
        } catch (AccessDeniedException) {
        }

        $this->assertSame([[AbstractEntityVoter::EDIT, $session]], $asked);
    }

    public function testAnothersSessionIsNotRenamed(): void
    {
        $session = $this->session('Ada and her agent');
        $asked = [];
        $processor = $this->processor(granted: false, saves: false, asked: $asked);

        try {
            $processor->handleSubmissionWithData($this->post('Mallory'), $session);
            $this->fail('The session of another was let through.');
        } catch (AccessDeniedException) {
        }

        $this->assertSame('Ada and her agent', $session->getTitle());
    }

    public function testOnesOwnSessionIsRenamed(): void
    {
        $session = $this->session('Ada and her agent');
        $asked = [];
        $processor = $this->processor(granted: true, saves: true, asked: $asked);

        $form = $processor->handleSubmissionWithData($this->post('Engines'), $session);

        $this->assertTrue($form->isSubmitted() && $form->isValid());
        $this->assertSame('Engines', $session->getTitle());
        $this->assertSame([[AbstractEntityVoter::EDIT, $session]], $asked);
    }

    private function session(string $title): ClaudeConversation
    {
        return (new ClaudeConversation('/sessions/'.Uuid::v7().'.yml'))->setTitle($title);
    }

    /**
     * The session's form as its page posts it.
     */
    private function post(string $title): Request
    {
        return Request::create('/', 'POST', ['session_form' => ['title' => $title]]);
    }

    /**
     * The processor over the real form, the conversation's voter answering
     * `$granted` to whatever it is asked.
     *
     * @param list<array{string, object}> $asked what the voter was asked, in order
     */
    private function processor(bool $granted, bool $saves, array &$asked): SessionFormProcessor
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($saves ? $this->once() : $this->never())->method('flush');

        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(function (mixed $attribute, mixed $subject) use (&$asked, $granted): bool {
            $asked[] = [$attribute, $subject];

            return $granted;
        });

        $processor = new SessionFormProcessor(
            Forms::createFormFactoryBuilder()->addExtension(new HttpFoundationExtension())->getFormFactory(),
            new RequestStack(),
            $this->createStub(UrlGeneratorInterface::class),
            $entityManager,
        );
        $processor->setAuthorizationChecker($checker);

        return $processor;
    }
}
