<?php
/**
 * BethelGen Portal — RESTful API
 * File: api/index.php
 * 
 * Uses SQLite (via PDO) so no MySQL config needed for demo.
 * Switch DB_DSN to MySQL for production.
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

session_start();

// ── Database Setup ────────────────────────────────────────────
define('DB_FILE', __DIR__ . '/../data/bethelgen.sqlite');

function getDB(): PDO {
    if (!is_dir(dirname(DB_FILE))) mkdir(dirname(DB_FILE), 0777, true);
    $pdo = new PDO('sqlite:' . DB_FILE);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    initSchema($pdo);
    return $pdo;
}

function initSchema(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            email TEXT UNIQUE NOT NULL,
            password TEXT NOT NULL,
            role TEXT DEFAULT 'client',
            phone TEXT,
            address TEXT,
            created_at TEXT DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS policies (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            client_id INTEGER NOT NULL,
            policy_no TEXT UNIQUE NOT NULL,
            type TEXT NOT NULL,
            coverage TEXT,
            premium REAL,
            effectivity TEXT,
            expiry TEXT,
            status TEXT DEFAULT 'Active',
            FOREIGN KEY(client_id) REFERENCES users(id)
        );

        CREATE TABLE IF NOT EXISTS claims (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            policy_id INTEGER NOT NULL,
            client_id INTEGER NOT NULL,
            claim_no TEXT UNIQUE NOT NULL,
            incident_date TEXT,
            description TEXT,
            amount REAL,
            status TEXT DEFAULT 'Filed',
            admin_notes TEXT,
            filed_at TEXT DEFAULT (datetime('now')),
            updated_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY(policy_id) REFERENCES policies(id),
            FOREIGN KEY(client_id) REFERENCES users(id)
        );

        CREATE TABLE IF NOT EXISTS documents (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            claim_id INTEGER,
            client_id INTEGER NOT NULL,
            filename TEXT NOT NULL,
            filetype TEXT,
            filesize INTEGER,
            uploaded_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY(claim_id) REFERENCES claims(id),
            FOREIGN KEY(client_id) REFERENCES users(id)
        );

        CREATE TABLE IF NOT EXISTS messages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            client_id INTEGER NOT NULL,
            sender_role TEXT NOT NULL,
            sender_name TEXT NOT NULL,
            message TEXT NOT NULL,
            sent_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY(client_id) REFERENCES users(id)
        );

        CREATE TABLE IF NOT EXISTS notifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            client_id INTEGER NOT NULL,
            title TEXT NOT NULL,
            body TEXT,
            is_read INTEGER DEFAULT 0,
            created_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY(client_id) REFERENCES users(id)
        );

        CREATE TABLE IF NOT EXISTS admin_notifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            type TEXT NOT NULL,
            title TEXT NOT NULL,
            body TEXT,
            ref_id INTEGER,
            ref_type TEXT,
            is_read INTEGER DEFAULT 0,
            due_date TEXT,
            created_at TEXT DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS calendar_tasks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            description TEXT,
            task_type TEXT DEFAULT 'general',
            due_date TEXT NOT NULL,
            priority TEXT DEFAULT 'normal',
            status TEXT DEFAULT 'pending',
            ref_id INTEGER,
            ref_type TEXT,
            created_at TEXT DEFAULT (datetime('now'))
        );
    ");

    // Seed default data if empty
    $count = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($count == 0) seedData($pdo);
}

function seedData(PDO $pdo): void {
    // Admin
    $pdo->prepare("INSERT INTO users (name,email,password,role,phone) VALUES (?,?,?,?,?)")
        ->execute(['Admin User','admin@bethelgen.com', password_hash('Admin@123',PASSWORD_DEFAULT),'admin','(052) 481-0000']);

    // Sample clients
    $clients = [
        ['Maria Santos','maria@email.com','Client@123','(09)12-345-6789','Legazpi City, Albay'],
        ['Juan dela Cruz','juan@email.com','Client@123','(09)98-765-4321','Daraga, Albay'],
        ['Ana Reyes','ana@email.com','Client@123','(09)55-111-2222','Tabaco City, Albay'],
    ];
    $stmt = $pdo->prepare("INSERT INTO users (name,email,password,role,phone,address) VALUES (?,?,?,?,?,?)");
    foreach ($clients as $c) {
        $stmt->execute([$c[0],$c[1],password_hash($c[2],PASSWORD_DEFAULT),'client',$c[3],$c[4]]);
    }

    // Sample policies
    $policies = [
        [2,'POL-2024-0001','Motor Car','Toyota Vios 2022',8500,'2024-01-15','2025-01-14','Active'],
        [2,'POL-2024-0002','Fire Insurance','Residential - 123 Rizal St',12000,'2024-03-01','2025-02-28','Active'],
        [3,'POL-2024-0003','Motor Car','Honda Civic 2021',9200,'2024-02-10','2025-02-09','Expired'],
        [3,'POL-2025-0001','Surety Bond','Performance Bond - DPWH',25000,'2025-01-01','2025-12-31','Active'],
        [4,'POL-2025-0002','Marine Insurance','Cargo - Manila-Legaspi Route',18000,'2025-03-01','2026-02-28','Active'],
    ];
    $s2 = $pdo->prepare("INSERT INTO policies (client_id,policy_no,type,coverage,premium,effectivity,expiry,status) VALUES (?,?,?,?,?,?,?,?)");
    foreach ($policies as $p) $s2->execute($p);

    // Sample claims
    $claims = [
        [1,2,'CLM-2024-001','2024-06-10','Vehicular accident along Maharlika Highway. Front bumper damage.',35000,'Approved','Claim verified and approved.'],
        [2,2,'CLM-2024-002','2024-09-15','Fire incident in residential kitchen. Partial damage.',85000,'Pending','Under investigation by adjuster.'],
        [4,3,'CLM-2025-001','2025-02-20','Collision with another vehicle at Peñaranda St intersection.',42000,'Filed','Awaiting document submission.'],
    ];
    $s3 = $pdo->prepare("INSERT INTO claims (policy_id,client_id,claim_no,incident_date,description,amount,status,admin_notes) VALUES (?,?,?,?,?,?,?,?)");
    foreach ($claims as $c) $s3->execute($c);

    // Sample messages
    $msgs = [
        [2,'client','Maria Santos','Good day! I would like to inquire about my policy renewal for POL-2024-0001.'],
        [2,'admin','Branch Admin','Good day Ms. Santos! Your policy is due for renewal on January 14, 2025. We will send you the renewal notice.'],
        [3,'client','Juan dela Cruz','My claim CLM-2024-002 has been pending for weeks. Any update?'],
    ];
    $s4 = $pdo->prepare("INSERT INTO messages (client_id,sender_role,sender_name,message) VALUES (?,?,?,?)");
    foreach ($msgs as $m) $s4->execute($m);

    // Sample notifications
    $notifs = [
        [2,'Policy Renewal Reminder','Your Motor Car policy POL-2024-0001 expires on January 14, 2025.',0],
        [2,'Claim Approved','Your claim CLM-2024-001 has been approved for ₱35,000.',1],
        [3,'Claim Update','Your claim CLM-2024-002 is now under investigation by our adjuster.',0],
    ];
    $s5 = $pdo->prepare("INSERT INTO notifications (client_id,title,body,is_read) VALUES (?,?,?,?)");
    foreach ($notifs as $n) $s5->execute($n);

    // Sample document records
    $docs = [
        [1,2,'police_report_CLM2024001.pdf','application/pdf',204800],
        [1,2,'photos_damage.jpg','image/jpeg',512000],
        [3,3,'collision_photos.jpg','image/jpeg',408600],
    ];
    $s6 = $pdo->prepare("INSERT INTO documents (claim_id,client_id,filename,filetype,filesize) VALUES (?,?,?,?,?)");
    foreach ($docs as $d) $s6->execute($d);

    // Admin notifications seed
    $today    = date('Y-m-d');
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    $adminNotifs = [
        ['new_claim','New Claim Filed','Maria Santos filed claim CLM-2024-002 for Fire Insurance (PHP 85000).',2,'claim',0,$today],
        ['new_claim','New Claim Filed','Juan dela Cruz filed claim CLM-2025-001 for Motor Car (PHP 42000).',3,'claim',0,$today],
        ['new_document','Documents Uploaded','2 documents uploaded by Maria Santos for CLM-2024-001.',1,'document',0,$today],
        ['policy_expiry','Policy Expiring Tomorrow','POL-2024-0001 (Maria Santos) expires tomorrow. Action required.',1,'policy',0,$tomorrow],
        ['pending_approval','Claim Pending Too Long','CLM-2024-002 has been Pending for over 7 days.',2,'claim',0,$today],
    ];
    $s7 = $pdo->prepare("INSERT INTO admin_notifications (type,title,body,ref_id,ref_type,is_read,due_date) VALUES (?,?,?,?,?,?,?)");
    foreach ($adminNotifs as $n) $s7->execute($n);

    // Calendar tasks seed
    $calTasks = [
        ['Review CLM-2024-002 Documents','Fire claim by Maria Santos needs document review.','document_review',date('Y-m-d',strtotime('+1 day')),'high','pending',2,'claim'],
        ['Approve/Deny CLM-2025-001','Motor car collision by Juan dela Cruz. Awaiting decision.','claim_approval',date('Y-m-d',strtotime('+2 days')),'high','pending',3,'claim'],
        ['Policy Renewal: POL-2024-0001','Motor Car policy for Maria Santos expires soon.','policy_renewal',date('Y-m-d',strtotime('+3 days')),'high','pending',1,'policy'],
        ['Policy Renewal: POL-2024-0002','Fire Insurance for Maria Santos renewal coordination.','policy_renewal',date('Y-m-d',strtotime('+5 days')),'normal','pending',2,'policy'],
        ['Monthly Claims Audit','Review all claims and generate report for branch manager.','audit',date('Y-m-d',strtotime('+7 days')),'normal','pending',null,null],
        ['Follow-Up: Juan dela Cruz','Follow up on pending documents for CLM-2025-001.','follow_up',date('Y-m-d',strtotime('+2 days')),'normal','pending',3,'claim'],
        ['Quarterly Report','Prepare Q2 branch performance report for head office.','report',date('Y-m-d',strtotime('+14 days')),'low','pending',null,null],
        ['Client Verification: Ana Reyes','Verify identity documents for new client.','client_verification',$today,'normal','pending',4,'client'],
    ];
    $s8 = $pdo->prepare("INSERT INTO calendar_tasks (title,description,task_type,due_date,priority,status,ref_id,ref_type) VALUES (?,?,?,?,?,?,?,?)");
    foreach ($calTasks as $t) $s8->execute($t);
}

// ── Request Routing ───────────────────────────────────────────
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $input['action'] ?? ($_GET['action'] ?? '');

$routes = [
    // Auth
    'login'               => 'actionLogin',
    'register'            => 'actionRegister',
    'logout'              => 'actionLogout',
    'session_check'       => 'actionSessionCheck',
    // Policies
    'get_policies'        => 'actionGetPolicies',
    'get_all_policies'    => 'actionGetAllPolicies',
    // Claims
    'get_claims'          => 'actionGetClaims',
    'get_all_claims'      => 'actionGetAllClaims',
    'file_claim'          => 'actionFileClaim',
    'update_claim'        => 'actionUpdateClaim',
    // Documents
    'upload_document'     => 'actionUploadDocument',
    'get_documents'       => 'actionGetDocuments',
    // Messages
    'get_messages'        => 'actionGetMessages',
    'send_message'        => 'actionSendMessage',
    // Notifications
    'get_notifications'   => 'actionGetNotifications',
    'mark_notif_read'     => 'actionMarkNotifRead',
    // Users
    'get_users'           => 'actionGetUsers',
    'update_user_status'  => 'actionUpdateUser',
    // Reports
    'get_report'          => 'actionGetReport',
    // Admin policy assign
    'assign_policy'       => 'actionAssignPolicy',
    // Validation test endpoint
    'validate_form'           => 'actionValidateForm',
    // Admin notifications
    'get_admin_notifications' => 'actionGetAdminNotifications',
    'mark_admin_notif_read'   => 'actionMarkAdminNotifRead',
    'generate_due_alerts'     => 'actionGenerateDueAlerts',
    // Calendar tasks
    'get_calendar_tasks'      => 'actionGetCalendarTasks',
    'add_calendar_task'       => 'actionAddCalendarTask',
    'update_calendar_task'    => 'actionUpdateCalendarTask',
    'delete_calendar_task'    => 'actionDeleteCalendarTask',
];

if (isset($routes[$action])) {
    $fn = $routes[$action];
    echo json_encode($fn($input, getDB()));
} else {
    echo json_encode(['success'=>false, 'error'=>'Unknown action: '.$action]);
}

// ══════════════════════════════════════════════════════════════
// ACTION HANDLERS
// ══════════════════════════════════════════════════════════════

function actionLogin(array $d, PDO $db): array {
    $email    = trim($d['email'] ?? '');
    $password = $d['password'] ?? '';

    // Validation
    if (!$email || !$password) return ['success'=>false,'error'=>'Email and password are required.'];
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return ['success'=>false,'error'=>'Invalid email format.'];

    $stmt = $db->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password']))
        return ['success'=>false,'error'=>'Invalid email or password.'];

    $_SESSION['user_id'] = $user['id'];
    $_SESSION['role']    = $user['role'];

    return ['success'=>true, 'user'=>[
        'id'=>$user['id'],'name'=>$user['name'],'email'=>$user['email'],
        'role'=>$user['role'],'phone'=>$user['phone']
    ]];
}

function actionRegister(array $d, PDO $db): array {
    $name     = trim($d['name']     ?? '');
    $email    = trim($d['email']    ?? '');
    $password = $d['password']      ?? '';
    $phone    = trim($d['phone']    ?? '');
    $address  = trim($d['address']  ?? '');

    // Validation
    $errors = [];
    if (strlen($name) < 2)      $errors[] = 'Full name must be at least 2 characters.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email address.';
    if (strlen($password) < 8)  $errors[] = 'Password must be at least 8 characters.';
    if (!preg_match('/[A-Z]/', $password)) $errors[] = 'Password must contain an uppercase letter.';
    if (!preg_match('/[0-9]/', $password)) $errors[] = 'Password must contain a number.';
    if ($errors) return ['success'=>false,'errors'=>$errors,'error'=>implode(' ', $errors)];

    // Check duplicate
    $check = $db->prepare("SELECT id FROM users WHERE email = ?");
    $check->execute([$email]);
    if ($check->fetch()) return ['success'=>false,'error'=>'Email already registered.'];

    $stmt = $db->prepare("INSERT INTO users (name,email,password,phone,address) VALUES (?,?,?,?,?)");
    $stmt->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT),$phone,$address]);

    return ['success'=>true,'message'=>'Registration successful. You may now log in.','id'=>$db->lastInsertId()];
}

function actionLogout(array $d, PDO $db): array {
    session_destroy();
    return ['success'=>true];
}

function actionSessionCheck(array $d, PDO $db): array {
    return ['success'=>true,'logged_in'=>!empty($_SESSION['user_id']),'session'=>$_SESSION];
}

function actionGetPolicies(array $d, PDO $db): array {
    $clientId = (int)($d['client_id'] ?? 0);
    $search   = trim($d['search'] ?? '');
    $type     = trim($d['type']   ?? '');
    $status   = trim($d['status'] ?? '');

    $where = ['p.client_id = ?']; $params = [$clientId];
    if ($search) { $where[] = "(p.policy_no LIKE ? OR p.coverage LIKE ?)"; $params[]='%'.$search.'%'; $params[]='%'.$search.'%'; }
    if ($type)   { $where[] = "p.type = ?";   $params[] = $type; }
    if ($status) { $where[] = "p.status = ?"; $params[] = $status; }

    $sql = "SELECT p.*, u.name AS client_name FROM policies p JOIN users u ON u.id=p.client_id WHERE ".implode(' AND ',$where)." ORDER BY p.id DESC";
    $stmt = $db->prepare($sql); $stmt->execute($params);
    return ['success'=>true,'data'=>$stmt->fetchAll()];
}

function actionGetAllPolicies(array $d, PDO $db): array {
    $search = trim($d['search'] ?? '');
    $type   = trim($d['type']   ?? '');
    $where = ['1=1']; $params = [];
    if ($search) { $where[] = "(p.policy_no LIKE ? OR u.name LIKE ? OR p.coverage LIKE ?)"; $s='%'.$search.'%'; $params=[$s,$s,$s]; }
    if ($type)   { $where[] = "p.type = ?"; $params[]=$type; }
    $sql = "SELECT p.*, u.name AS client_name FROM policies p JOIN users u ON u.id=p.client_id WHERE ".implode(' AND ',$where)." ORDER BY p.id DESC";
    $stmt = $db->prepare($sql); $stmt->execute($params);
    return ['success'=>true,'data'=>$stmt->fetchAll()];
}

function actionGetClaims(array $d, PDO $db): array {
    $clientId = (int)($d['client_id'] ?? 0);
    $status   = trim($d['status'] ?? '');
    $where = ['c.client_id = ?']; $params = [$clientId];
    if ($status) { $where[] = "c.status = ?"; $params[]=$status; }
    $sql = "SELECT c.*, p.policy_no, p.type AS policy_type FROM claims c JOIN policies p ON p.id=c.policy_id WHERE ".implode(' AND ',$where)." ORDER BY c.id DESC";
    $stmt = $db->prepare($sql); $stmt->execute($params);
    return ['success'=>true,'data'=>$stmt->fetchAll()];
}

function actionGetAllClaims(array $d, PDO $db): array {
    $status = trim($d['status'] ?? '');
    $search = trim($d['search'] ?? '');
    $where = ['1=1']; $params = [];
    if ($status) { $where[] = "c.status = ?"; $params[]=$status; }
    if ($search) { $where[] = "(c.claim_no LIKE ? OR u.name LIKE ?)"; $s='%'.$search.'%'; $params[]=$s; $params[]=$s; }
    $sql = "SELECT c.*, p.policy_no, p.type AS policy_type, u.name AS client_name
            FROM claims c JOIN policies p ON p.id=c.policy_id JOIN users u ON u.id=c.client_id
            WHERE ".implode(' AND ',$where)." ORDER BY c.id DESC";
    $stmt = $db->prepare($sql); $stmt->execute($params);
    return ['success'=>true,'data'=>$stmt->fetchAll()];
}

function actionFileClaim(array $d, PDO $db): array {
    $clientId   = (int)($d['client_id']   ?? 0);
    $policyId   = (int)($d['policy_id']   ?? 0);
    $incidentDate = trim($d['incident_date'] ?? '');
    $description  = trim($d['description']  ?? '');
    $amount       = (float)($d['amount']    ?? 0);

    $errors = [];
    if (!$policyId)    $errors[] = 'Please select a policy.';
    if (!$incidentDate)$errors[] = 'Incident date is required.';
    if (strlen($description)<10) $errors[] = 'Description must be at least 10 characters.';
    if ($amount <= 0)  $errors[] = 'Claim amount must be greater than 0.';
    if ($errors) return ['success'=>false,'error'=>implode(' ',$errors)];

    // Verify policy belongs to client
    $pol = $db->prepare("SELECT id FROM policies WHERE id=? AND client_id=?");
    $pol->execute([$policyId,$clientId]);
    if (!$pol->fetch()) return ['success'=>false,'error'=>'Invalid policy selected.'];

    $claimNo = 'CLM-'.date('Y').'-'.str_pad(rand(1,9999),4,'0',STR_PAD_LEFT);
    $stmt = $db->prepare("INSERT INTO claims (policy_id,client_id,claim_no,incident_date,description,amount) VALUES (?,?,?,?,?,?)");
    $stmt->execute([$policyId,$clientId,$claimNo,$incidentDate,$description,$amount]);
    $claimId = $db->lastInsertId();

    // Auto-notification
    $db->prepare("INSERT INTO notifications (client_id,title,body) VALUES (?,?,?)")
       ->execute([$clientId,'Claim Filed Successfully',"Your claim $claimNo has been filed and is under review."]);

    return ['success'=>true,'message'=>"Claim $claimNo filed successfully.",'claim_id'=>$claimId,'claim_no'=>$claimNo];
}

function actionUpdateClaim(array $d, PDO $db): array {
    $id     = (int)($d['id']     ?? 0);
    $status = trim($d['status']  ?? '');
    $notes  = trim($d['notes']   ?? '');

    $valid = ['Filed','Pending','Approved','Denied'];
    if (!in_array($status,$valid)) return ['success'=>false,'error'=>'Invalid status.'];

    $stmt = $db->prepare("UPDATE claims SET status=?, admin_notes=?, updated_at=datetime('now') WHERE id=?");
    $stmt->execute([$status,$notes,$id]);

    // Get claim for notification
    $cl = $db->query("SELECT * FROM claims WHERE id=$id")->fetch();
    if ($cl) {
        $db->prepare("INSERT INTO notifications (client_id,title,body) VALUES (?,?,?)")
           ->execute([$cl['client_id'],"Claim Status Updated","Your claim {$cl['claim_no']} status is now: $status."]);
    }

    return ['success'=>true,'message'=>'Claim updated successfully.'];
}

function actionUploadDocument(array $d, PDO $db): array {
    $clientId = (int)($d['client_id'] ?? 0);
    $claimId  = (int)($d['claim_id']  ?? 0) ?: null;
    $filename = trim($d['filename']   ?? '');
    $filetype = trim($d['filetype']   ?? '');
    $filesize = (int)($d['filesize']  ?? 0);

    if (!$filename) return ['success'=>false,'error'=>'Filename is required.'];

    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    if (!in_array($ext,['pdf','jpg','jpeg','png'])) return ['success'=>false,'error'=>'Only PDF, JPG, and PNG files are allowed.'];
    if ($filesize > 5*1024*1024) return ['success'=>false,'error'=>'File must be under 5MB.'];

    $stmt = $db->prepare("INSERT INTO documents (claim_id,client_id,filename,filetype,filesize) VALUES (?,?,?,?,?)");
    $stmt->execute([$claimId,$clientId,$filename,$filetype,$filesize]);

    return ['success'=>true,'message'=>'Document recorded successfully.','id'=>$db->lastInsertId()];
}

function actionGetDocuments(array $d, PDO $db): array {
    $clientId = (int)($d['client_id'] ?? 0);
    $sql = "SELECT d.*, u.name AS client_name FROM documents d JOIN users u ON u.id=d.client_id";
    $params = [];
    if ($clientId) { $sql .= " WHERE d.client_id=?"; $params[]=$clientId; }
    $sql .= " ORDER BY d.id DESC";
    $stmt = $db->prepare($sql); $stmt->execute($params);
    return ['success'=>true,'data'=>$stmt->fetchAll()];
}

function actionGetMessages(array $d, PDO $db): array {
    $clientId = (int)($d['client_id'] ?? 0);
    if (!$clientId) return ['success'=>false,'error'=>'Client ID required.'];
    $stmt = $db->prepare("SELECT * FROM messages WHERE client_id=? ORDER BY id ASC");
    $stmt->execute([$clientId]);
    return ['success'=>true,'data'=>$stmt->fetchAll()];
}

function actionSendMessage(array $d, PDO $db): array {
    $clientId   = (int)($d['client_id']   ?? 0);
    $senderRole = trim($d['sender_role']  ?? '');
    $senderName = trim($d['sender_name']  ?? '');
    $message    = trim($d['message']      ?? '');

    if (!$message || strlen($message)<2) return ['success'=>false,'error'=>'Message cannot be empty.'];
    if (strlen($message)>1000) return ['success'=>false,'error'=>'Message too long (max 1000 chars).'];

    $stmt = $db->prepare("INSERT INTO messages (client_id,sender_role,sender_name,message) VALUES (?,?,?,?)");
    $stmt->execute([$clientId,$senderRole,$senderName,$message]);
    return ['success'=>true,'message'=>'Message sent.','id'=>$db->lastInsertId()];
}

function actionGetNotifications(array $d, PDO $db): array {
    $clientId = (int)($d['client_id'] ?? 0);
    $stmt = $db->prepare("SELECT * FROM notifications WHERE client_id=? ORDER BY id DESC LIMIT 20");
    $stmt->execute([$clientId]);
    $items = $stmt->fetchAll();
    $unread = array_filter($items, fn($n)=>!$n['is_read']);
    return ['success'=>true,'data'=>$items,'unread_count'=>count($unread)];
}

function actionMarkNotifRead(array $d, PDO $db): array {
    $clientId = (int)($d['client_id'] ?? 0);
    $db->prepare("UPDATE notifications SET is_read=1 WHERE client_id=?")->execute([$clientId]);
    return ['success'=>true];
}

function actionGetUsers(array $d, PDO $db): array {
    $search = trim($d['search'] ?? '');
    $sql = "SELECT id,name,email,role,phone,address,created_at FROM users WHERE role='client'";
    $params = [];
    if ($search) { $sql.=" AND (name LIKE ? OR email LIKE ?)"; $s='%'.$search.'%'; $params=[$s,$s]; }
    $sql .= " ORDER BY id DESC";
    $stmt = $db->prepare($sql); $stmt->execute($params);
    return ['success'=>true,'data'=>$stmt->fetchAll()];
}

function actionUpdateUser(array $d, PDO $db): array {
    $id   = (int)($d['id']   ?? 0);
    $name = trim($d['name']  ?? '');
    $phone= trim($d['phone'] ?? '');
    if (!$name) return ['success'=>false,'error'=>'Name is required.'];
    $db->prepare("UPDATE users SET name=?,phone=? WHERE id=?")->execute([$name,$phone,$id]);
    return ['success'=>true,'message'=>'User updated.'];
}

function actionAssignPolicy(array $d, PDO $db): array {
    $clientId  = (int)($d['client_id'] ?? 0);
    $type      = trim($d['type']       ?? '');
    $coverage  = trim($d['coverage']   ?? '');
    $premium   = (float)($d['premium'] ?? 0);
    $effectivity = trim($d['effectivity'] ?? '');
    $expiry      = trim($d['expiry']      ?? '');

    if (!$clientId||!$type||!$effectivity||!$expiry) return ['success'=>false,'error'=>'All fields required.'];
    $policyNo = 'POL-'.date('Y').'-'.str_pad(rand(1,9999),4,'0',STR_PAD_LEFT);
    $stmt = $db->prepare("INSERT INTO policies (client_id,policy_no,type,coverage,premium,effectivity,expiry) VALUES (?,?,?,?,?,?,?)");
    $stmt->execute([$clientId,$policyNo,$type,$coverage,$premium,$effectivity,$expiry]);

    $db->prepare("INSERT INTO notifications (client_id,title,body) VALUES (?,?,?)")
       ->execute([$clientId,'New Policy Assigned',"Policy $policyNo ($type) has been assigned to your account."]);

    return ['success'=>true,'message'=>"Policy $policyNo assigned.",'policy_no'=>$policyNo];
}

function actionGetReport(array $d, PDO $db): array {
    $from = trim($d['from'] ?? date('Y-01-01'));
    $to   = trim($d['to']   ?? date('Y-12-31'));

    $totalClaims  = $db->query("SELECT COUNT(*) FROM claims WHERE filed_at BETWEEN '$from' AND '$to 23:59:59'")->fetchColumn();
    $approvedCl   = $db->query("SELECT COUNT(*) FROM claims WHERE status='Approved' AND filed_at BETWEEN '$from' AND '$to 23:59:59'")->fetchColumn();
    $pendingCl    = $db->query("SELECT COUNT(*) FROM claims WHERE status='Pending'  AND filed_at BETWEEN '$from' AND '$to 23:59:59'")->fetchColumn();
    $totalAmount  = $db->query("SELECT COALESCE(SUM(amount),0) FROM claims WHERE status='Approved' AND filed_at BETWEEN '$from' AND '$to 23:59:59'")->fetchColumn();
    $totalPolicies= $db->query("SELECT COUNT(*) FROM policies WHERE status='Active'")->fetchColumn();
    $totalClients = $db->query("SELECT COUNT(*) FROM users WHERE role='client'")->fetchColumn();
    $totalDocs    = $db->query("SELECT COUNT(*) FROM documents")->fetchColumn();
    $totalMsgs    = $db->query("SELECT COUNT(*) FROM messages")->fetchColumn();

    $claimsByType = $db->query("
        SELECT p.type, COUNT(c.id) AS count, COALESCE(SUM(c.amount),0) AS total
        FROM claims c JOIN policies p ON p.id=c.policy_id
        WHERE c.filed_at BETWEEN '$from' AND '$to 23:59:59'
        GROUP BY p.type ORDER BY count DESC
    ")->fetchAll();

    $recentClaims = $db->query("
        SELECT c.claim_no, u.name AS client_name, p.type, c.amount, c.status, c.filed_at
        FROM claims c JOIN users u ON u.id=c.client_id JOIN policies p ON p.id=c.policy_id
        WHERE c.filed_at BETWEEN '$from' AND '$to 23:59:59'
        ORDER BY c.id DESC LIMIT 10
    ")->fetchAll();

    return ['success'=>true,'report'=>[
        'period'=>['from'=>$from,'to'=>$to],
        'summary'=>[
            'total_claims'=>(int)$totalClaims,'approved_claims'=>(int)$approvedCl,
            'pending_claims'=>(int)$pendingCl,'total_payout'=>(float)$totalAmount,
            'active_policies'=>(int)$totalPolicies,'total_clients'=>(int)$totalClients,
            'total_documents'=>(int)$totalDocs,'total_messages'=>(int)$totalMsgs
        ],
        'claims_by_type'=>$claimsByType,
        'recent_claims'=>$recentClaims
    ]];
}

function actionValidateForm(array $d, PDO $db): array {
    $form = $d['form'] ?? '';
    $fields = $d['fields'] ?? [];
    $errors = [];
    switch($form) {
        case 'login':
            if (empty($fields['email'])||!filter_var($fields['email'],FILTER_VALIDATE_EMAIL)) $errors['email']='Valid email required.';
            if (empty($fields['password'])||strlen($fields['password'])<6) $errors['password']='Password too short.';
            break;
        case 'claim':
            if (empty($fields['policy_id'])) $errors['policy_id']='Select a policy.';
            if (empty($fields['incident_date'])) $errors['incident_date']='Incident date required.';
            if (empty($fields['description'])||strlen($fields['description'])<10) $errors['description']='Description too short.';
            if (empty($fields['amount'])||(float)$fields['amount']<=0) $errors['amount']='Amount must be positive.';
            break;
    }
    return ['success'=>empty($errors),'errors'=>$errors,'valid'=>empty($errors)];
}

// ── Admin Notifications ───────────────────────────────────────

function actionGetAdminNotifications(array $d, PDO $db): array {
    // Auto-generate due alerts before returning
    autoGenerateDueAlerts($db);

    $unreadOnly = !empty($d['unread_only']);
    $sql = "SELECT * FROM admin_notifications";
    if ($unreadOnly) $sql .= " WHERE is_read=0";
    $sql .= " ORDER BY id DESC LIMIT 50";
    $items = $db->query($sql)->fetchAll();
    $unread = $db->query("SELECT COUNT(*) FROM admin_notifications WHERE is_read=0")->fetchColumn();
    return ['success'=>true,'data'=>$items,'unread_count'=>(int)$unread];
}

function actionMarkAdminNotifRead(array $d, PDO $db): array {
    $id = (int)($d['id'] ?? 0);
    if ($id) {
        $db->prepare("UPDATE admin_notifications SET is_read=1 WHERE id=?")->execute([$id]);
    } else {
        $db->exec("UPDATE admin_notifications SET is_read=1");
    }
    return ['success'=>true];
}

function actionGenerateDueAlerts(array $d, PDO $db): array {
    autoGenerateDueAlerts($db);
    return ['success'=>true,'message'=>'Due alerts generated.'];
}

function autoGenerateDueAlerts(PDO $db): void {
    $today    = date('Y-m-d');
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    $in3days  = date('Y-m-d', strtotime('+3 days'));

    // Policies expiring within 3 days — alert once per policy per day
    $expiring = $db->query("
        SELECT p.*, u.name AS client_name
        FROM policies p JOIN users u ON u.id=p.client_id
        WHERE p.status='Active' AND p.expiry BETWEEN '$today' AND '$in3days'
    ")->fetchAll();
    foreach ($expiring as $pol) {
        $exists = $db->prepare("SELECT id FROM admin_notifications WHERE ref_id=? AND ref_type='policy' AND type='policy_expiry' AND date(created_at)=?");
        $exists->execute([$pol['id'], $today]);
        if (!$exists->fetch()) {
            $daysLeft = (int)((strtotime($pol['expiry']) - strtotime($today)) / 86400);
            $label = $daysLeft===0 ? 'TODAY' : ($daysLeft===1 ? 'tomorrow' : "in $daysLeft days");
            $db->prepare("INSERT INTO admin_notifications (type,title,body,ref_id,ref_type,due_date) VALUES (?,?,?,?,?,?)")
               ->execute(['policy_expiry',"Policy Expiring $label",
                   "Policy {$pol['policy_no']} ({$pol['client_name']} — {$pol['type']}) expires {$label}. Please contact client.",
                   $pol['id'],'policy',$pol['expiry']]);
        }
    }

    // Claims pending/filed for more than 5 days
    $staleClaims = $db->query("
        SELECT c.*, u.name AS client_name
        FROM claims c JOIN users u ON u.id=c.client_id
        WHERE c.status IN ('Filed','Pending')
          AND julianday('$today') - julianday(c.filed_at) > 5
    ")->fetchAll();
    foreach ($staleClaims as $cl) {
        $exists = $db->prepare("SELECT id FROM admin_notifications WHERE ref_id=? AND ref_type='claim' AND type='stale_claim' AND date(created_at)=?");
        $exists->execute([$cl['id'], $today]);
        if (!$exists->fetch()) {
            $days = (int)(strtotime($today) - strtotime($cl['filed_at']))/86400;
            $db->prepare("INSERT INTO admin_notifications (type,title,body,ref_id,ref_type,due_date) VALUES (?,?,?,?,?,?)")
               ->execute(['stale_claim',"Claim Pending {$days}+ Days",
                   "Claim {$cl['claim_no']} ({$cl['client_name']}) has been {$cl['status']} for over {$days} days. Please review.",
                   $cl['id'],'claim',$today]);
        }
    }

    // Documents uploaded but not reviewed (older than 1 day with no claim status change)
    $pendingDocs = $db->query("
        SELECT d.id, d.client_id, d.claim_id, d.filename, d.uploaded_at, u.name AS client_name
        FROM documents d JOIN users u ON u.id=d.client_id
        WHERE d.claim_id IS NOT NULL
          AND julianday('$today') - julianday(d.uploaded_at) >= 1
    ")->fetchAll();
    foreach ($pendingDocs as $doc) {
        $exists = $db->prepare("SELECT id FROM admin_notifications WHERE ref_id=? AND ref_type='document' AND type='document_review' AND date(created_at)=?");
        $exists->execute([$doc['id'], $today]);
        if (!$exists->fetch()) {
            $db->prepare("INSERT INTO admin_notifications (type,title,body,ref_id,ref_type,due_date) VALUES (?,?,?,?,?,?)")
               ->execute(['document_review','Document Awaiting Review',
                   "Document '{$doc['filename']}' uploaded by {$doc['client_name']} is awaiting review.",
                   $doc['id'],'document',$today]);
        }
    }
}

// ── Calendar Tasks ────────────────────────────────────────────

function actionGetCalendarTasks(array $d, PDO $db): array {
    $month  = trim($d['month']  ?? date('Y-m'));  // e.g. "2025-05"
    $status = trim($d['status'] ?? '');

    $where = ["strftime('%Y-%m', due_date) = ?"]; $params = [$month];
    if ($status) { $where[] = "status=?"; $params[]=$status; }

    $sql = "SELECT * FROM calendar_tasks WHERE ".implode(' AND ',$where)." ORDER BY due_date ASC, priority DESC";
    $stmt = $db->prepare($sql); $stmt->execute($params);
    $tasks = $stmt->fetchAll();

    // Also get all tasks (for mini calendar dots)
    $all = $db->query("SELECT id,due_date,priority,status,title FROM calendar_tasks ORDER BY due_date ASC")->fetchAll();

    // Overdue count
    $overdue = $db->query("SELECT COUNT(*) FROM calendar_tasks WHERE status='pending' AND due_date < '".date('Y-m-d')."'")->fetchColumn();

    return ['success'=>true,'data'=>$tasks,'all'=>$all,'overdue_count'=>(int)$overdue];
}

function actionAddCalendarTask(array $d, PDO $db): array {
    $title    = trim($d['title']    ?? '');
    $desc     = trim($d['description'] ?? '');
    $type     = trim($d['task_type']?? 'general');
    $dueDate  = trim($d['due_date'] ?? '');
    $priority = trim($d['priority'] ?? 'normal');

    if (!$title)   return ['success'=>false,'error'=>'Task title is required.'];
    if (!$dueDate) return ['success'=>false,'error'=>'Due date is required.'];

    $stmt = $db->prepare("INSERT INTO calendar_tasks (title,description,task_type,due_date,priority) VALUES (?,?,?,?,?)");
    $stmt->execute([$title,$desc,$type,$dueDate,$priority]);
    $id = $db->lastInsertId();

    // Also add admin notification for new task
    $db->prepare("INSERT INTO admin_notifications (type,title,body,ref_id,ref_type,due_date) VALUES (?,?,?,?,?,?)")
       ->execute(['new_task','Task Scheduled',"New task: \"$title\" is due on $dueDate.",$id,'task',$dueDate]);

    return ['success'=>true,'message'=>'Task added.','id'=>$id];
}

function actionUpdateCalendarTask(array $d, PDO $db): array {
    $id     = (int)($d['id']     ?? 0);
    $status = trim($d['status']  ?? '');
    $title  = trim($d['title']   ?? '');
    $desc   = trim($d['description'] ?? '');
    $dueDate= trim($d['due_date'] ?? '');
    $priority=trim($d['priority']?? '');

    if (!$id) return ['success'=>false,'error'=>'Task ID required.'];
    $valid = ['pending','done','cancelled'];
    if ($status && !in_array($status,$valid)) return ['success'=>false,'error'=>'Invalid status.'];

    $sets=[]; $params=[];
    if ($status)  { $sets[]="status=?";      $params[]=$status; }
    if ($title)   { $sets[]="title=?";       $params[]=$title; }
    if ($desc)    { $sets[]="description=?"; $params[]=$desc; }
    if ($dueDate) { $sets[]="due_date=?";    $params[]=$dueDate; }
    if ($priority){ $sets[]="priority=?";    $params[]=$priority; }
    if (!$sets) return ['success'=>false,'error'=>'Nothing to update.'];

    $params[]=$id;
    $db->prepare("UPDATE calendar_tasks SET ".implode(',',$sets)." WHERE id=?")->execute($params);
    return ['success'=>true,'message'=>'Task updated.'];
}

function actionDeleteCalendarTask(array $d, PDO $db): array {
    $id = (int)($d['id'] ?? 0);
    if (!$id) return ['success'=>false,'error'=>'Task ID required.'];
    $db->prepare("DELETE FROM calendar_tasks WHERE id=?")->execute([$id]);
    return ['success'=>true,'message'=>'Task deleted.'];
}
