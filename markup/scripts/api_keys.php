<?php
/**
 * Server-side proxy for Salesdrive / Dilovod / Telegram integrations.
 *
 * Secrets are loaded from configuration (environment variables) and are NEVER
 * returned to the browser. All outbound requests validate TLS certificates.
 */

header('Content-Type: application/json; charset=utf-8');

$configFile = file_exists(__DIR__ . '/config.php')
    ? __DIR__ . '/config.php'
    : __DIR__ . '/config.sample.php';
$config = require $configFile;

/**
 * Send a JSON response and stop.
 */
function respond($data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit();
}

/**
 * Trim and strip control characters from a scalar user value.
 */
function clean($value): string
{
    if (!is_scalar($value)) {
        return '';
    }
    $value = (string) $value;
    $value = preg_replace('/[\x00-\x1F\x7F]/u', '', $value);
    return trim($value);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(['success' => false, 'error' => 'Method not allowed'], 405);
}

$type = clean($_POST['type'] ?? '');

if ($type === 'salesdrive') {
    $key = $config['salesdrive_api_key'];
    if ($key === '') {
        respond(['success' => false, 'error' => 'Integration not configured'], 500);
    }

    $data = $_POST['request_data'] ?? [];
    if (!is_array($data)) {
        respond(['success' => false, 'error' => 'Invalid payload'], 400);
    }

    $email = clean($data['email'] ?? '');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        respond(['success' => false, 'error' => 'Invalid email'], 400);
    }

    $requestData = [
        'getResultData' => 1,
        'lName'         => clean($data['lName'] ?? ''),
        'fName'         => clean($data['fName'] ?? ''),
        'phone'         => clean($data['phone'] ?? ''),
        'email'         => $email,
        'comment'       => clean($data['comment'] ?? ''),
    ];

    $curl = curl_init($config['salesdrive_url']);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl, CURLOPT_POST, true);
    curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($requestData));
    curl_setopt($curl, CURLOPT_HTTPHEADER, ['X-Api-Key: ' . $key]);
    curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);

    $response = curl_exec($curl);
    curl_close($curl);

    $decoded = json_decode((string) $response, true);
    if (!is_array($decoded)) {
        respond(['success' => false, 'error' => 'Upstream error'], 502);
    }
    respond($decoded);
}

if ($type === 'dilovod') {
    $key = $config['dilovod_api_key'];
    if ($key === '') {
        respond(['success' => false, 'error' => 'Integration not configured'], 500);
    }

    $data = $_POST['request_data'] ?? [];
    if (!is_array($data)) {
        respond(['success' => false, 'error' => 'Invalid payload'], 400);
    }

    $email = clean($data['email'] ?? '');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        respond(['success' => false, 'error' => 'Invalid email'], 400);
    }

    $clientName      = clean($data['name'] ?? '') ?: 'Иван Иванов';
    $clientPhone     = clean($data['phone'] ?? '') ?: '+380502222222';
    $clientEmail     = $email ?: 'qwerty@asdf.com';
    $clientRemark    = clean($data['remark'] ?? '') ?: 'Примечание, созданное автоматически';
    $clientSalesdrive = clean($data['salesdrive'] ?? '') ?: 'salesdrive id';

    $detailsArray = [
        "phones" => [
            ["pr" => $clientPhone, "kind" => "phone"]
        ],
        "emails" => [
            ["pr" => $clientEmail, "kind" => "email"]
        ],
        "messengers" => [], "urls" => [],
        "attributes" => [
            ["pr" => $clientSalesdrive, "kind" => "other"]
        ],
        "notes" => [
            ["pr" => $clientRemark, "kind" => "text"]
        ],
        "codes" => [
            ["pr" => "", "kind" => "taxCode"],
            ["pr" => "", "kind" => "socialCode"],
            ["pr" => "", "descr" => "", "kind" => "branchCode"],
            ["pr" => "", "descr" => "", "kind" => "koatyy"],
            ["pr" => "", "descr" => "", "kind" => "kopfg"],
            ["pr" => "", "descr" => "", "kind" => "katottg"]
        ],
        "names" => [], "addresses" => [], "certificates" => [],
        "eReporting" => [
            ["kind" => "taxOffice", "regData" => ["STI_NAME" => "", "C_RAJ" => "", "C_REG" => "", "STI_EDRPOU" => "", "C_STI" => ""]]
        ],
        "otherReqs" => [
            ["pr" => $clientSalesdrive, "kind" => "text"]
        ]
    ];

    $packetData = [
        'key'     => $key,
        'version' => '0.25',
        'action'  => 'saveObject',
        'params'  => [
            'header' => [
                'id'           => 'catalogs.persons',
                'code'         => '',
                'isGroup'      => 0,
                'name'         => [
                    'uk' => $clientName,
                    'ru' => ''
                ],
                'phone'        => $clientPhone,
                'email'        => $clientEmail,
                'details'      => json_encode($detailsArray, JSON_UNESCAPED_UNICODE),
                'personType'   => '1004000000000035',
                'state'        => '1111500000000005',
                'jurisdiction' => '1118000000001001'
            ]
        ]
    ];

    $jsonString = json_encode($packetData, JSON_UNESCAPED_UNICODE);
    $postString = 'packet=' . urlencode($jsonString);

    $curl = curl_init($config['dilovod_url']);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl, CURLOPT_POST, true);
    curl_setopt($curl, CURLOPT_POSTFIELDS, $postString);
    curl_setopt($curl, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
    curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);

    $response = curl_exec($curl);
    curl_close($curl);
    $res = json_decode((string) $response, true);
    if (is_array($res) && isset($res['result']) && $res['result'] === 'ok') {
        respond(['success' => true]);
    }
    respond(['success' => false], 502);
}

if ($type === 'telegram') {
    $token  = $config['telegram_bot_token'];
    $chatId = $config['telegram_chat_id'];
    if ($token === '' || $chatId === '') {
        respond(['success' => false, 'error' => 'Integration not configured'], 500);
    }

    $message = clean($_POST['message'] ?? '');
    if ($message === '') {
        respond(['success' => false, 'error' => 'Empty message'], 400);
    }

    $curl = curl_init('https://api.telegram.org/bot' . $token . '/sendMessage');
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl, CURLOPT_POST, true);
    curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query([
        'chat_id' => $chatId,
        'text'    => $message,
    ]));
    curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);

    curl_exec($curl);
    curl_close($curl);
    respond(['success' => true]);
}

respond(['success' => false, 'error' => 'Unknown type'], 400);
