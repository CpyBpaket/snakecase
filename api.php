<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');

$dbFile = 'db.json';

// Создаем базу данных, если её нет
if (!file_exists($dbFile)) {
    $initialData = [
        "users" => [
            "melfi" => ["balance" => 1000, "chat_id" => "7702051194"],
            "yustia" => ["balance" => 500, "chat_id" => "7702051194"],
            "test" => ["balance" => 100, "chat_id" => ""]
        ]
    ];
    file_put_contents($dbFile, json_encode($initialData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

$db = json_decode(file_get_contents($dbFile), true);
$action = $_GET['action'] ?? '';

// Получение информации о пользователе
if ($action === 'get_user') {
    $username = strtolower(trim($_GET['username'] ?? ''));
    if (isset($db['users'][$username])) {
        echo json_encode(['success' => true, 'user' => $db['users'][$username]]);
    } else {
        // Если пользователя нет — регистрируем с стартовым балансом
        $db['users'][$username] = ['balance' => 500, 'chat_id' => ''];
        file_put_contents($dbFile, json_encode($db, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        echo json_encode(['success' => true, 'user' => $db['users'][$username]]);
    }
    exit;
}

// Обработка перевода
if ($action === 'transfer') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    $sender = strtolower(trim($input['sender'] ?? ''));
    $recipient = strtolower(trim($input['recipient'] ?? ''));
    $amount = floatval($input['amount'] ?? 0);
    $comment = trim($input['comment'] ?? '');

    if (!$sender || !$recipient || $amount <= 0) {
        echo json_encode(['success' => false, 'error' => 'Некорректные данные']);
        exit;
    }

    if ($sender === $recipient) {
        echo json_encode(['success' => false, 'error' => 'Нельзя переводить самому себе']);
        exit;
    }

    // Создаем профили, если их нет
    if (!isset($db['users'][$sender])) {
        $db['users'][$sender] = ['balance' => 0, 'chat_id' => ''];
    }
    if (!isset($db['users'][$recipient])) {
        $db['users'][$recipient] = ['balance' => 0, 'chat_id' => ''];
    }

    // Проверка баланса
    if ($db['users'][$sender]['balance'] < $amount) {
        echo json_encode(['success' => false, 'error' => 'Недостаточно средств']);
        exit;
    }

    // Выполнение транзакции
    $db['users'][$sender]['balance'] -= $amount;
    $db['users'][$recipient]['balance'] += $amount;

    file_put_contents($dbFile, json_encode($db, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    // Отправка уведомления получателю через Telegram Bot API
    $botToken = '8607492769:AAFpWHx4UEB18HzHv6JYnukiNbXtMEAAWSc';
    $chatId = '7702051194'; // ID чата для получения сообщений

    $messageText = "💎 <b>Вы получили деньги в TON Кошелёк</b>\n\n"
                 . "<b>Сумма:</b> +" . number_format($amount, 2, ',', ' ') . " ₴\n"
                 . "<b>Отправитель:</b> @" . $sender . "\n"
                 . ($comment ? "<b>Комментарий:</b> " . htmlspecialchars($comment) : "");

    $ch = curl_init("https://api.telegram.org/bot{$botToken}/sendMessage");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
        'chat_id' => $chatId,
        'text' => $messageText,
        'parse_mode' => 'HTML'
    ]));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_exec($ch);
    curl_close($ch);

    echo json_encode([
        'success' => true,
        'new_balance' => $db['users'][$sender]['balance']
    ]);
    exit;
}
?>
