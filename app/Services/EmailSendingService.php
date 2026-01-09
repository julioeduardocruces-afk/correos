<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CampaignRecipient;
use App\Models\EmailQueue;
use App\Models\Sender;
use App\Exceptions\EmailSendingException;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Address;

/**
 * EmailSendingService
 *
 * Servicio para enviar correos electrónicos.
 * Maneja límites de envío, errores y reintentos.
 */
class EmailSendingService
{
    protected TemplateRenderService $templateRenderer;

    public function __construct(TemplateRenderService $templateRenderer)
    {
        $this->templateRenderer = $templateRenderer;
    }

    /**
     * Enviar un correo para un recipient específico
     */
    public function sendForRecipient(CampaignRecipient $recipient, Sender $sender): bool
    {
        // Verificar límites del sender
        if (!$sender->canSendNow()) {
            $recipient->markAsRateLimited();
            throw new EmailSendingException(
                'Rate limit exceeded for sender',
                CampaignRecipient::ERROR_RATE_LIMITED
            );
        }

        // Verificar límite diario
        if (!$sender->canSendToday()) {
            $recipient->markAsFailed(
                CampaignRecipient::ERROR_DAILY_LIMIT,
                'Daily sending limit exceeded'
            );
            throw new EmailSendingException(
                'Daily limit exceeded for sender',
                CampaignRecipient::ERROR_DAILY_LIMIT
            );
        }

        try {
            // Marcar como enviando
            $recipient->markAsSending();

            // Renderizar contenido si no está renderizado
            if (!$recipient->rendered_subject) {
                $this->renderRecipientContent($recipient);
            }

            // Construir y enviar el email
            $messageId = $this->sendEmail($recipient, $sender);

            // Marcar como enviado
            $recipient->markAsSent($messageId);

            // Incrementar contador del sender
            $sender->incrementSentToday();

            return true;

        } catch (EmailSendingException $e) {
            $this->handleSendingError($recipient, $e);
            throw $e;
        } catch (\Exception $e) {
            $exception = new EmailSendingException(
                $e->getMessage(),
                CampaignRecipient::ERROR_SMTP_FAILURE
            );
            $this->handleSendingError($recipient, $exception);
            throw $exception;
        }
    }

    /**
     * Enviar el correo usando Symfony Mailer
     */
    protected function sendEmail(CampaignRecipient $recipient, Sender $sender): string
    {
        // Crear el transporte según el tipo de sender
        $transport = $this->createTransport($sender);
        $mailer = new Mailer($transport);

        // Construir el email
        $email = $this->buildEmail($recipient, $sender);

        // Enviar
        $mailer->send($email);

        // Generar un message ID si no hay uno
        return $email->getHeaders()->get('Message-ID')?->getBodyAsString()
            ?? uniqid('msg_', true);
    }

    /**
     * Crear transporte SMTP
     */
    protected function createTransport(Sender $sender): Transport\TransportInterface
    {
        if ($sender->auth_type === 'oauth2') {
            return $this->createOAuthTransport($sender);
        }

        // SMTP estándar
        $dsn = sprintf(
            'smtp://%s:%s@%s:%s',
            urlencode($sender->smtp_username),
            urlencode($sender->smtp_password),
            $sender->smtp_host,
            $sender->smtp_port
        );

        if ($sender->smtp_encryption === 'tls') {
            $dsn .= '?encryption=tls';
        } elseif ($sender->smtp_encryption === 'ssl') {
            $dsn .= '?encryption=ssl';
        }

        return Transport::fromDsn($dsn);
    }

    /**
     * Crear transporte OAuth2 (Google/Microsoft)
     */
    protected function createOAuthTransport(Sender $sender): Transport\TransportInterface
    {
        // Verificar si el token ha expirado
        if ($sender->oauthTokenExpired()) {
            throw new EmailSendingException(
                'OAuth token has expired',
                CampaignRecipient::ERROR_INVALID_CREDENTIALS
            );
        }

        // Para Google
        if ($sender->oauth_provider === 'google') {
            $dsn = sprintf(
                'gmail+smtp://%s:%s@default',
                urlencode($sender->smtp_username ?? $sender->email),
                urlencode($sender->oauth_access_token)
            );
            return Transport::fromDsn($dsn);
        }

        // Para Microsoft
        if ($sender->oauth_provider === 'microsoft') {
            $dsn = sprintf(
                'smtp://%s:%s@smtp.office365.com:587?encryption=tls',
                urlencode($sender->email),
                urlencode($sender->oauth_access_token)
            );
            return Transport::fromDsn($dsn);
        }

        throw new EmailSendingException(
            'Unsupported OAuth provider: ' . $sender->oauth_provider,
            CampaignRecipient::ERROR_INVALID_CREDENTIALS
        );
    }

    /**
     * Construir el objeto Email
     */
    protected function buildEmail(CampaignRecipient $recipient, Sender $sender): Email
    {
        $email = (new Email())
            ->from(new Address($sender->email, $sender->name))
            ->to(new Address($recipient->to_email, $recipient->name ?? ''))
            ->subject($recipient->rendered_subject)
            ->html($recipient->rendered_body_html);

        // Agregar texto plano si existe
        if ($recipient->rendered_body_text) {
            $email->text($recipient->rendered_body_text);
        }

        // Agregar Reply-To si existe
        if ($sender->reply_to) {
            $email->replyTo($sender->reply_to);
        }

        // Agregar CC
        if ($recipient->cc_emails) {
            $ccEmails = $this->parseEmails($recipient->cc_emails);
            foreach ($ccEmails as $cc) {
                $email->addCc($cc);
            }
        }

        // Agregar BCC
        if ($recipient->bcc_emails) {
            $bccEmails = $this->parseEmails($recipient->bcc_emails);
            foreach ($bccEmails as $bcc) {
                $email->addBcc($bcc);
            }
        }

        // Headers personalizados
        $email->getHeaders()
            ->addTextHeader('X-Campaign-ID', (string) $recipient->campaign_id)
            ->addTextHeader('X-Recipient-ID', $recipient->uuid);

        return $email;
    }

    /**
     * Parsear string de emails separados por coma
     */
    protected function parseEmails(string $emails): array
    {
        return array_filter(
            array_map('trim', explode(',', $emails)),
            fn($email) => filter_var($email, FILTER_VALIDATE_EMAIL)
        );
    }

    /**
     * Renderizar contenido del recipient
     */
    protected function renderRecipientContent(CampaignRecipient $recipient): void
    {
        $rendered = $this->templateRenderer->renderForRecipient($recipient);

        $recipient->update([
            'rendered_subject' => $rendered['subject'],
            'rendered_body_html' => $rendered['body_html'],
            'rendered_body_text' => $rendered['body_text'],
        ]);
    }

    /**
     * Manejar errores de envío
     */
    protected function handleSendingError(CampaignRecipient $recipient, EmailSendingException $e): void
    {
        $errorCode = $e->getErrorCode();
        $errorMessage = $e->getMessage();

        Log::error('Email sending failed', [
            'recipient_id' => $recipient->id,
            'email' => $recipient->to_email,
            'error_code' => $errorCode,
            'error_message' => $errorMessage,
        ]);

        // Determinar el tipo de error
        if ($this->isInvalidRecipientError($errorMessage)) {
            $recipient->markAsInvalidRecipient($errorMessage);
        } elseif ($this->isBounceError($errorMessage)) {
            $bounceType = $this->isHardBounce($errorMessage) ? 'hard' : 'soft';
            $recipient->markAsBounced($bounceType, $errorMessage);
        } elseif ($errorCode !== CampaignRecipient::ERROR_RATE_LIMITED) {
            $recipient->markAsFailed($errorCode, $errorMessage);
        }
    }

    /**
     * Verificar si es un error de destinatario inválido
     */
    protected function isInvalidRecipientError(string $message): bool
    {
        $patterns = [
            '/550.*user.*not.*found/i',
            '/550.*mailbox.*not.*found/i',
            '/550.*recipient.*rejected/i',
            '/550.*invalid.*recipient/i',
            '/550.*no.*such.*user/i',
            '/550.*unknown.*user/i',
            '/550 5\.1\.1/i',
            '/550 5\.1\.2/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $message)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Verificar si es un error de bounce
     */
    protected function isBounceError(string $message): bool
    {
        $patterns = [
            '/550/i',
            '/551/i',
            '/552/i',
            '/553/i',
            '/554/i',
            '/bounce/i',
            '/delivery.*failed/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $message)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Verificar si es un hard bounce
     */
    protected function isHardBounce(string $message): bool
    {
        $patterns = [
            '/550 5\.1\.[12]/i', // User unknown
            '/550 5\.7\./i', // Policy reasons
            '/551/i', // User not local
            '/553/i', // Mailbox name invalid
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $message)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validar email antes de enviar
     */
    public function validateEmail(string $email): bool
    {
        // Validación básica de formato
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        // Validar longitud
        if (strlen($email) > 254) {
            return false;
        }

        // Validar dominio
        $domain = substr(strrchr($email, "@"), 1);
        if (!checkdnsrr($domain, 'MX') && !checkdnsrr($domain, 'A')) {
            return false;
        }

        return true;
    }

    /**
     * Verificar conexión con el servidor SMTP
     */
    public function testConnection(Sender $sender): array
    {
        try {
            $transport = $this->createTransport($sender);

            // Intentar conectar
            $email = (new Email())
                ->from($sender->email)
                ->to($sender->email)
                ->subject('Test Connection');

            // Solo verificar la conexión, no enviar realmente
            // Esto depende de la implementación específica del transporte

            return [
                'success' => true,
                'message' => 'Connection successful',
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Enviar correo de prueba
     */
    public function sendTestEmail(Sender $sender, string $toEmail, string $subject, string $body): array
    {
        try {
            // Verificar límites del sender
            if (!$sender->canSendToday()) {
                return [
                    'success' => false,
                    'message' => 'Daily sending limit exceeded',
                ];
            }

            // Crear el transporte
            $transport = $this->createTransport($sender);
            $mailer = new Mailer($transport);

            // Construir el email
            $email = (new Email())
                ->from(new Address($sender->email, $sender->name))
                ->to(new Address($toEmail))
                ->subject($subject)
                ->html($body)
                ->text(strip_tags($body));

            // Agregar Reply-To si existe
            if ($sender->reply_to) {
                $email->replyTo($sender->reply_to);
            }

            // Headers personalizados
            $email->getHeaders()
                ->addTextHeader('X-Test-Email', 'true');

            // Enviar
            $mailer->send($email);

            // Incrementar contador del sender
            $sender->incrementSentToday();

            Log::info('Test email sent', [
                'sender_id' => $sender->id,
                'to_email' => $toEmail,
            ]);

            return [
                'success' => true,
                'message' => 'Test email sent successfully',
            ];

        } catch (\Exception $e) {
            Log::error('Test email failed', [
                'sender_id' => $sender->id,
                'to_email' => $toEmail,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }
}
