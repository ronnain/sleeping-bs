<?php

namespace Mail;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use Template\NewsletterTemplate\NewsletterTemplate;
use Template\SubscriptionTemplate\SubscriptionTemplate;
use Contact\Contact;

require_once 'vendor/phpmailer/phpmailer/src/Exception.php';
require_once 'vendor/phpmailer/phpmailer/src/PHPMailer.php';
require_once 'vendor/phpmailer/phpmailer/src/SMTP.php';
require_once 'template/NewsletterTemplate.php';
require_once 'template/SubscriptionTemplate.php';

class Mail {

    /**
     * Échappe une valeur fournie par un visiteur avant de l'injecter dans le corps HTML ou le sujet d'un e-mail.
     */
    static function esc($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    static function setHeadermail($mail) {
        global $mailHost, $mailPort, $mailAdressServer, $mailPassWord;

        //Server settings
        $mail->isSMTP();
        //Enable SMTP debugging
        // 0 = off (for production use)
        // 1 = client messages
        // 2 = client and server messages
        $mail->SMTPDebug = 0;
        //Ask for HTML-friendly debug output
        $mail->Debugoutput = 'html';
        //Set the hostname of the mail server
        $mail->Host = $mailHost;
        // use
        // $mail->Host = gethostbyname('smtp.gmail.com');
        // if your network does not support SMTP over IPv6
        //Set the SMTP port number - 587 for authenticated TLS, a.k.a. RFC4409 SMTP submission
        $mail->Port = $mailPort;
        //Set the encryption system to use - ssl (deprecated) or tls
        $mail->SMTPSecure = 'tls';
        //Whether to use SMTP authentication
        $mail->SMTPAuth = true;
        //Username to use for SMTP authentication - use full email address for gmail
        $mail->Username = $mailAdressServer;
        //Password to use for SMTP authentication
        $mail->Password = $mailPassWord;
        //Set who the message is to be sent from
        $mail->setFrom( $mailAdressServer, 'Sommeil Profond');

        //Content
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
    }

    static function sendBonus($firstName, $subscriberMail, $unsubcribeKey) {

        global $siteWebLink;
        $unsubcribeLink = $siteWebLink.'/desabonnement/'.$unsubcribeKey;

        $mail = new PHPMailer(true);                              // Passing `true` enables exceptions
        try {
            Mail::setHeadermail($mail);
            //Set who the message is to be sent to
            $mail->addAddress($subscriberMail, $firstName);

            $mail->addAttachment('./bonus/Guide_du_bon_dormeur.pdf');

            //Set the subject line
            $mail->Subject = "Bienvenue " . self::esc($firstName) . " - Guide du Bon Dormeur";
            //Read an HTML message body from an external file, convert referenced images to embedded,
            //convert HTML into a basic plain-text alternative body

            $messageHTML =  'Bonjour '.self::esc($firstName).',<br/>
            <br/>
            Merci pour ton inscription.<br/>
            <br/>
            À travers mon blog et ce guide du Bon Dormeur, j\'espère pouvoir t\'apporter les réponses que tu cherches.<br/>
            <br/>
            Passe une bonne nuit,<br/>
            Romain';

            $mail->Body = SubscriptionTemplate::get($messageHTML, $unsubcribeLink, $subscriberMail);

            //Replace the plain text body with one created manually
            $messageText = "Bonjour ".$firstName.",

            Merci pour ton inscription.

            À travers mon blog et ce guide du Bon Dormeur, j'espère pouvoir t'apporter les réponses que tu cherches.

            Passe une bonne nuit,

            Romain

            Lien de désabonnement:".$unsubcribeLink;


            $mail->AltBody = $messageText;

            $mail->send();

            $result = new \stdClass();
            $result->success = true;

            echo json_encode($result);

        } catch (Exception $e) {
            echo 'Message could not be sent.';
            echo 'Mailer Error: ' . $mail->ErrorInfo;
        }
    }

    static function removeHTMLTagAndKeepLink($html) {
        $textString = preg_replace_callback('/<a\s+(?:[^>]*?\s+)?href=(["\'])(.*?)\1[^>]*>(.*?)<\/a>/i', function($match) {
            $linkText = $match[3];
            $linkUrl = $match[2];
            return $linkText . '(' . $linkUrl . ')';
        }, $html);

        return strip_tags($textString);
    }

    static function sendSubNotification($firstName, $email, $referer, $browser) {
        $mail = new PHPMailer(true);
        Mail::setHeaderMail($mail);
        global $mailAdressServer;
        $mail->setFrom( $mailAdressServer, 'Bot Sommeil Profond');
        $mail->SMTPKeepAlive = true;

        $mail->CharSet = 'UTF-8';
        //Set the subject line

        $mail->Subject = "New sub : " . self::esc($firstName);
        $mail->Body = "You receive a new sub from ". self::esc($firstName).": ".self::esc($email).".<br/><br>
        From the page : ". self::esc($referer) ."<br/><br/>
        Browser : ". self::esc($browser) . "<br/><br/>
        Putain continue comme ça! Tu gères ! :D";

        $mail->AltBody = "You receive a new sub from $firstName ($email).\n
        From the page : ". $referer .".\n\n
        Browser : ". $browser . "\n\n
        Putain continue comme ça! Tu gères ! :D";

        $mail->addAddress('romain.geffrault+sub@gmail.com', 'Romain');

        try {
            $mail->send();
        } catch (Exception $e) {
            //Reset the connection to abort sending this message
            //The loop will continue trying to send to the rest of the list
            $mail->getSMTPInstance()->reset();
        }
        $mail->clearAddresses();
    }

    static function sendContactProblem($email, $message) {
        $mail = new PHPMailer(true);
        Mail::setHeaderMail($mail);
        global $mailAdressServer;
        $mail->setFrom( $mailAdressServer, 'Bot Sommeil Profond');
        $mail->SMTPKeepAlive = true;

        $mail->CharSet = 'UTF-8';
        //Set the subject line

        $mail->Subject = "New problem";
        $mail->Body = "You receive a new problem from : ".self::esc($email).".<br/><br>".
                            self::esc($message);

        $mail->AltBody = "You receive a new problem from : ".$email.".\n\n".
                            $message;

        // L'e-mail du visiteur est facultatif : addReplyTo('') lèverait une exception
        if ($email !== '') {
            $mail->addReplyTo($email);
        }
        $mail->addAddress('romain.geffrault+contactproblem@gmail.com', 'Romain');

        try {
            $mail->send();
        } catch (Exception $e) {
            //Reset the connection to abort sending this message
            //The loop will continue trying to send to the rest of the list
            $mail->getSMTPInstance()->reset();
        }
        $mail->clearAddresses();
    }

    static function sendCommentNotification($firstName) {
        $mail = new PHPMailer(true);
        Mail::setHeadermail($mail);
        global $mailAdressServer;
        $mail->setFrom( $mailAdressServer, 'Bot Sommeil Profond');
        $mail->SMTPKeepAlive = true;

        $mail->CharSet = 'UTF-8';
        //Set the subject line

        $mail->Subject = "New comment : " . self::esc($firstName);
        $mail->Body = "You receive a new comment from ". self::esc($firstName).".<br/><br>
        From the page :". self::esc($_SERVER['HTTP_REFERER'] ?? '').".<br/><br/>
        C'est bon signe mon gars !";

        $mail->AltBody = "You receive a new comment from". $firstName.".\n\n
        From the page :". ($_SERVER['HTTP_REFERER'] ?? '').".\n\n
        C'est bon signe mon gars !";

        $mail->addAddress('romain.geffrault+sub@gmail.com', 'Romain');

        try {
            $mail->send();
        } catch (Exception $e) {
            //Reset the connection to abort sending this message
            //The loop will continue trying to send to the rest of the list
            $mail->getSMTPInstance()->reset();
        }
        $mail->clearAddresses();
    }

    static function sendMailMessage($firstName, $email, $message) {
        $mail = new PHPMailer(true);
        Mail::setHeadermail($mail);
        global $mailAdressServer;
        $mail->setFrom( $mailAdressServer, 'Message Sommeil Profond');
        $mail->SMTPKeepAlive = true;

        $mail->CharSet = 'UTF-8';
        //Set the subject line

        $mail->Subject = "New message from : " . self::esc($firstName) . " " . self::esc($email);
        $mail->Body = $message;
        $mail->AltBody = $message;

        $mail->addReplyTo($email, $firstName);
        $mail->addAddress('romain.geffrault@gmail.com', 'Sommeil Profond');
        $isSend = false;
        try {
        $isSend = $mail->send();
        } catch (Exception $e) {
            //Reset the connection to abort sending this message
            //The loop will continue trying to send to the rest of the list
            $mail->getSMTPInstance()->reset();
            $isSend = false;
        }
        $mail->clearAddresses();

        return $isSend;
    }
}


?>