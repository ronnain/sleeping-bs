<?php
require_once 'bddFunctions.php';
require 'img.php';
require_once 'contact/contact.php';
require_once 'mail/Mail.php';
require_once 'mail/NewsLetterCampaign.php';

use Mail\Mail;
use Contact\Contact;
use Mail\NewsLetterCampaign;

/**
 * Nom d'article autorisé dans les chemins d'écriture (articles/, img/) : slug simple, sans « / » ni « . ».
 */
function isValidArticleName($articleName) {
    return is_string($articleName) && preg_match('/^[a-z0-9][a-z0-9_-]{0,100}$/D', $articleName) === 1;
}

function rejectInvalidArticleName() {
    http_response_code(400);
    echo 'invalid articleName';
    exit;
}

function getBrowser()
{
  $user_agent = $_SERVER['HTTP_USER_AGENT'];
  $browser = "N/A";

  $browsers = [
    '/msie/i' => 'Internet explorer',
    '/firefox/i' => 'Firefox',
    '/safari/i' => 'Safari',
    '/chrome/i' => 'Chrome',
    '/edge/i' => 'Edge',
    '/opera/i' => 'Opera',
    '/mobile/i' => 'Mobile browser',
  ];

  foreach ($browsers as $regex => $value) {
    if (preg_match($regex, $user_agent)) {
      $browser = $value;
    }
  }

  return $browser;
}

function handleContactCreation() {
    // Takes raw data from the request
    $json = file_get_contents('php://input');
    // Converts it into a PHP object
    $data = json_decode($json);
    if (!is_object($data) ||
        !property_exists($data, 'firstName') ||
        !property_exists($data, 'mail')) {
        echo 'fail retrieving parameters';
        return null;
    }
    $firstName = mb_substr((string)$data->firstName, 0, 60, 'UTF-8');
    $mail = (string)$data->mail;
    if (!filter_var($mail, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo 'invalid mail';
        return null;
    }
    $referer = property_exists($data, 'referer') ? (string)$data->referer : ($_SERVER['HTTP_REFERER'] ?? '');
    $browser = getBrowser();
    $unsubcribeKey = Contact::createContact(htmlspecialchars($firstName, ENT_COMPAT | ENT_HTML401), htmlspecialchars($mail, ENT_COMPAT | ENT_HTML401), $referer, $browser);
    // Valeurs brutes : l'échappement HTML est fait dans Mail.php, au moment de les injecter dans un e-mail
    Mail::sendBonus($firstName, $mail, $unsubcribeKey);
    Mail::sendSubNotification($firstName, $mail, $referer, $browser);
}

function storeContactProblem() {
    // Takes raw data from the request
    $json = file_get_contents('php://input');
    // Converts it into a PHP object
    $data = json_decode($json);
    if (!is_object($data) || !property_exists($data, 'message')) {
        echo json_encode('fail retrieving parameters');
        return null;
    }

    // L'e-mail est facultatif, mais s'il est fourni il doit être valide
    $mail = isset($data->mail) ? (string)$data->mail : '';
    if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode('invalid mail');
        return null;
    }
    $message = (string)$data->message;

    $success = Contact::createContactProblem(htmlspecialchars($mail, ENT_COMPAT | ENT_HTML401), htmlspecialchars($message, ENT_COMPAT | ENT_HTML401));
    // Valeurs brutes : l'échappement HTML est fait dans Mail.php
    Mail::sendContactProblem($mail, $message);
    echo json_encode($success);
}

function handleUnsubscribe() {
    // Takes raw data from the request
    $json = file_get_contents('php://input');
    // Converts it into a PHP object
    $data = json_decode($json);

    if (!$data || !property_exists($data, 'key')) {
            echo "{ 'fail': true }";
        return;
    }
    $unsubscribeKey = htmlspecialchars($data->key, ENT_COMPAT | ENT_HTML401);
    Contact::unsubscribeContact($unsubscribeKey);
    echo '{ "success": true }';
}

function handleGetComments() {
    if (!isset($_REQUEST['articleId'])) {
        echo 'fail retrieving parameters';
        return;
    }
    getComments($_REQUEST['articleId']);
}

function handleAddComment() {
    // Takes raw data from the request
    $json = file_get_contents('php://input');
    // Converts it into a PHP object
    $data = json_decode($json);

    if (!property_exists($data, 'firstName') ||
        !property_exists($data, 'comment') ||
        !property_exists($data, 'articleId')) {

        echo 'fail retrieving parameters';
        return;
    }
    $mainCommentId = property_exists($data, 'mainCommentId') ? $data->mainCommentId : null;

    addComment($data->firstName, htmlspecialchars($data->comment, ENT_COMPAT | ENT_HTML401), $data->articleId, $mainCommentId);
    Mail::sendCommentNotification($data->firstName);
}

function handleGetArticles() {
    getArticles();
}

function handleGetArticleByName() {
    if (!isset($_REQUEST['articleName']) || !is_string($_REQUEST['articleName'])) {
        echo 'fail retrieving parameters';
        return;
    }
    getArticleByName($_REQUEST['articleName']);
}

function handleGetOrtherArticles() {
    if (!isset($_REQUEST['articleName']) || !isset($_REQUEST['category'])
        || !is_string($_REQUEST['articleName']) || !is_string($_REQUEST['category'])) {
        echo 'fail retrieving parameters';
        return;
    }

    $category = $_REQUEST['category'];
    if ($category === 'all') {
        $category = 'other';
    }
    getOrtherArticles($_REQUEST['articleName'], $category);
}

function handleMailToAll() {
    // Takes raw data from the request
    $json = file_get_contents('php://input');
    // Converts it into a PHP object
    $data = json_decode($json);

    if (!property_exists($data, 'object') ||
        !property_exists($data, 'body') ||
        !property_exists($data, 'pseudo') ||
        !property_exists($data, 'token')) {
        echo 'fail retrieving parameters';
        return null;
    }

    if(!checkUserToken($data->pseudo, $data->token)) {
        echo 'Token expiry';
        return;
    }

    // Format body
    $htmlBody = str_replace('\n', '<br/>', $data->body);
    $htmlBody = preg_replace('/(^"|"$)*/', '', $htmlBody);
    $htmlBody = str_replace('\"', '"', $htmlBody);

    $altBody = str_replace('\n', ' ', $data->body);
    $altBody = preg_replace('/(^"|"$)*/', '', $altBody);
    $altBody = str_replace('\"', '"', $altBody);

    $subject = $data->object;

    $contacts = Contact::getAllMailContacts();
    array_push($contacts, Contact::getContactEndCampaign());

    NewsLetterCampaign::storeNewsletterCampaign($subject,$htmlBody, $contacts);

    $newsletterCampaign = NewsLetterCampaign::getLastNewsletterCampaign();
    ignore_user_abort(true);
    $response = NewsLetterCampaign::sendNewsletterCampaign($newsletterCampaign);

    echo json_encode($response);
}

function handleGetAllMails() {
    if(!isset($_REQUEST['pseudo']) || !isset($_REQUEST['token'])) {
        return;
    }
    if(!checkUserToken($_REQUEST['pseudo'], $_REQUEST['token'])) {
        print_r(json_encode("Token expiry"));
        return;
    }
    $contacts = Contact::getAllMailContactsDTO();
    print_r(json_encode($contacts));
}

function handleLogin(){
    sleep(1);
    if(!isset($_REQUEST['pseudo']) || !isset($_REQUEST['password'])) {
        return;
    }
    // Le htmlspecialchars reste UNIQUEMENT dans le calcul du hachage : les mots de passe existants
    // ont été hachés sous cette forme (un mot de passe contenant & < > " changerait de hash sinon).
    // Le pseudo, lui, va tel quel à la requête préparée.
    $password = md5(PREFIX_SALT.htmlspecialchars($_REQUEST['password'], ENT_COMPAT | ENT_HTML401).SUFFIX_SALT);
    $token = userLogin($_REQUEST['pseudo'], $password);
    print_r(json_encode($token));
}

function addNewArticle() {
    // Takes raw data from the request
    $json = file_get_contents('php://input');
    // Converts it into a PHP object
    $data = json_decode($json);

    if (!property_exists($data, 'articleText') ||
        !property_exists($data, 'article') ||
        !property_exists($data, 'pseudo') ||
        !property_exists($data, 'token')) {
        echo 'fail retrieving parameters';
        return null;
    }

    if(!checkUserToken($data->pseudo, $data->token)) {
        echo 'Token expiry';
        return;
    }

    $article = $data->article;

    if(!property_exists($article, 'title') ||
        !property_exists($article, 'articleName') ||
        !property_exists($article, 'img') ||
        !property_exists($article, 'imgTitle') ||
        !property_exists($article, 'description') ||
        !property_exists($article, 'metaDesc')){
        echo 'fail retrieving article parameters';
        return;
    }
    if (!isValidArticleName($article->articleName)) {
        rejectInvalidArticleName();
    }

    newArticleFile($article->articleName, $data->articleText);
    addNewArticleinfoToBDD($article);
    addArticleToSitemap($article->articleName);
}

function newArticleFile($articleName, $content) {
    if (!isValidArticleName($articleName)) {
        rejectInvalidArticleName();
    }
    $articlePath = "articles/" . $articleName . '.html';
    file_put_contents($articlePath, $content, LOCK_EX);
}

function addArticleToSitemap($articleName) {
    $url = 'https://sommeilprofond.fr/articles/' . $articleName;
    $xml = simplexml_load_file("../sitemap.xml") or die("Failed to load");
    $urlArticles = "https://sommeilprofond.fr/articles";
    $update = false;
    //print_r($xml);
    foreach ($xml->children() as $child)
    {
        $urlSitemap = (string) $child->loc;
        if($urlSitemap === $url) {
            $child->lastmod[0] = date("Y-m-d");
            $update = true;
            break;
        }
        // Update articles date
        if($urlSitemap === $urlArticles) {
            $child->lastmod[0] = date("Y-m-d");
        }
    }
    if(!$update){
        $newUrl = $xml->addChild('url');
        $newUrl->addChild('loc', 'https://sommeilprofond.fr/articles/' . $articleName);
        // save with the current date
        $newUrl->addChild('lastmod', date("Y-m-d"));
    }

    file_put_contents('../sitemap.xml', $xml->asXML());
}

function updateArticle() {
    // Takes raw data from the request
    $json = file_get_contents('php://input');
    // Converts it into a PHP object
    $data = json_decode($json);

    if (!property_exists($data, 'article') ||
        !property_exists($data, 'articleCreation') ||
        !property_exists($data, 'pseudo') ||
        !property_exists($data, 'token')) {
        echo 'fail retrieving parameters';
        return null;
    }

    if(!checkUserToken($data->pseudo, $data->token)) {
        echo 'Token expiry';
        return;
    }

    // Retrieve the data send in the request
    $article = $data->article;
    if (!property_exists($article, 'articleName')){
        echo 'fail retrieving article parameters';
        return;
    }
    if (!isValidArticleName($article->articleName)) {
        rejectInvalidArticleName();
    }

    $response = new stdClass();

    $articleContent = getFileDriveContentByName($article->articleName);
    $imgPropertiesList = getImgPropertiesList($articleContent);
    $articleContent = formatDriveDocContent($articleContent);
    $articleContent = getImgLinkCreditor($imgPropertiesList, $articleContent);
    $articleContent = imgToPicture($articleContent, $imgPropertiesList, $article->articleName);
    $articleContent = handleExternalLink($articleContent);

    $articleContent = prepareArticleProperties($article, $articleContent, $imgPropertiesList, $data);
    if (!$article->metaDesc || !$article->title) {
        echo "fail to retrieve meta-description or title : meta $article->metaDesc / title : $article->title";
        return;
    }

    // Finalisation
    newArticleFile($article->articleName, $articleContent);
    $response->fileCreation = true;
    // Add/update sitemap
    addArticleToSitemap($article->articleName);

    // Create IMG from article, if no params updateTextOnly
    if (!property_exists($data, 'updateTextOnly')) {
        createArticleImg($imgPropertiesList, $article->articleName, $response);
        $response->imgList = $imgPropertiesList;
    }

    // Update the bdd
    updateArticleTable($article);
    // Don't update articleconfig, if only the text has changed
    if (!property_exists($data, 'updateTextOnly')) {
        $articleId = getArticleId($article);
        updateArticleConfigTable($imgPropertiesList, $articleId);
    }

    echo json_encode($response);
}

function getArticleId($article) {
    return checkArticleExists($article->articleName);
}

function prepareArticleProperties($article, $articleContent, $imgPropertiesList, $data) {
    // Get title, if the title is not send in the request retrieve the H1 title in the content
    if (!property_exists($data, 'title')) {
        $article->title = html_entity_decode(getTitleFromArticleContent($articleContent), ENT_QUOTES);
    }

    // Get the meta description, if the meta is not send in the request, it is retrieved in the content ( ## Meta : ...##)
    if (!property_exists($data, 'metaDesc')) {
        $article->metaDesc = html_entity_decode(getMetaDescriptionFromArticleContent($articleContent), ENT_QUOTES);
    }
    $articleContent = removeMetaDescription($articleContent);
    $article->description = $article->metaDesc;

    // Get the img display in articles page
    if (!empty($imgPropertiesList)) {
        $article->img = "$article->articleName/img1";
        $article->imgTitle = $imgPropertiesList[0]->title;
    }
    return $articleContent;
}

function retryImgUpload() {
    if(!isset($_REQUEST['pseudo']) || !isset($_REQUEST['token'])) {
        return;
    }
    if(!checkUserToken($_REQUEST['pseudo'], $_REQUEST['token'])) {
        print_r(json_encode("Token expiry"));
        return;
    }
    if (!isset($_REQUEST['articleName'])) {
        echo 'fail retrieving parameters';
        return;
    }

    $response = new stdClass();

    $articleName = $_REQUEST['articleName'];
    if (!isValidArticleName($articleName)) {
        rejectInvalidArticleName();
    }
    $articleDataConfig = getArticleConfigDataByName($articleName);
    $listImg = $articleDataConfig->articleConfig['img'];
    createArticleImg($listImg, $articleName, $response);
    updateArticleConfigTable($listImg, $articleDataConfig->article['id']);

    $response->imgList = $listImg;
    echo json_encode($response);
}

function sendMessage() {
    // Takes raw data from the request
    $json = file_get_contents('php://input');
    // Converts it into a PHP object
    $data = json_decode($json);

    $return = new stdClass();

    if (empty($data->firstName) || empty($data->email) || empty($data->message)) {
        $return->error = 'fail retrieving parameters';
        echo json_encode($return);
        return;
    }
    if (!filter_var((string)$data->email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        $return->error = 'invalid mail';
        echo json_encode($return);
        return;
    }
    $data->firstName = mb_substr((string)$data->firstName, 0, 60, 'UTF-8');

    $message = htmlspecialchars((string)$data->message, ENT_COMPAT | ENT_HTML401);
    $message = preg_replace('/\\n/', '<br/>', $message);

    $return->isSend = Mail::sendMailMessage($data->firstName, $data->email, $message);

    echo json_encode($return);
}