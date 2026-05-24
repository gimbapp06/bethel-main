<?php
/**
 * BethelGen Portal — Automated Test Suite
 * File: tests/run_tests.php
 *
 * Usage: php tests/run_tests.php
 * Tests: Login, Registration, CRUD, Search/Filter, Reports,
 *        Input Validation, Error Handling, Session Handling
 */

define('API_URL', 'http://localhost/bethelgen/api/index.php');
define('PASS', '✅ PASS');
define('FAIL', '❌ FAIL');

$results = [];
$totalPass = 0;
$totalFail = 0;

// ── HTTP Helper ───────────────────────────────────────────────
function callAPI(string $action, array $data = [], ?string $cookie = null): array {
    $payload = json_encode(array_merge(['action' => $action], $data));
    $headers = ["Content-Type: application/json", "Content-Length: " . strlen($payload)];
    if ($cookie) $headers[] = "Cookie: $cookie";

    $ctx = stream_context_create(['http' => [
        'method'  => 'POST',
        'header'  => implode("\r\n", $headers),
        'content' => $payload,
        'ignore_errors' => true,
    ]]);

    $res = @file_get_contents(API_URL, false, $ctx);
    if ($res === false) return ['success'=>false,'error'=>'Connection failed. Is XAMPP running?'];
    $decoded = json_decode($res, true);
    return $decoded ?? ['success'=>false,'error'=>'Invalid JSON response: '.$res];
}

function test(string $group, string $name, bool $passed, string $detail = ''): void {
    global $results, $totalPass, $totalFail;
    $status = $passed ? PASS : FAIL;
    $passed ? $totalPass++ : $totalFail++;
    $results[$group][] = ['name'=>$name,'status'=>$status,'detail'=>$detail,'passed'=>$passed];
}

function printSection(string $title): void {
    echo "\n" . str_repeat('═', 60) . "\n";
    echo "  $title\n";
    echo str_repeat('═', 60) . "\n";
}

// ════════════════════════════════════════════════════════════
// TEST GROUP 1: Login Functionality
// ════════════════════════════════════════════════════════════
printSection('TEST 1: Login Functionality');

$r = callAPI('login', ['email'=>'admin@bethelgen.com','password'=>'Admin@123']);
test('Login','Admin login with valid credentials',
    $r['success']===true && ($r['user']['role']??'')===('admin'),
    "Role: ".($r['user']['role']??'none'));

$r = callAPI('login', ['email'=>'maria@email.com','password'=>'Client@123']);
test('Login','Client login with valid credentials',
    $r['success']===true && ($r['user']['role']??'')===('client'),
    "User: ".($r['user']['name']??'none'));

$r = callAPI('login', ['email'=>'admin@bethelgen.com','password'=>'WrongPassword']);
test('Login','Reject login with wrong password',
    $r['success']===false,
    "Error: ".($r['error']??'none'));

$r = callAPI('login', ['email'=>'noexist@email.com','password'=>'anything']);
test('Login','Reject login with non-existent email',
    $r['success']===false,
    "Error: ".($r['error']??'none'));

$r = callAPI('login', ['email'=>'','password'=>'']);
test('Login','Reject empty credentials',
    $r['success']===false,
    "Error: ".($r['error']??'none'));

// ════════════════════════════════════════════════════════════
// TEST GROUP 2: Registration
// ════════════════════════════════════════════════════════════
printSection('TEST 2: Registration');

$testEmail = 'testuser_'.time().'@email.com';
$r = callAPI('register', ['name'=>'Test User','email'=>$testEmail,'password'=>'Test@1234','phone'=>'09123456789','address'=>'Legazpi City']);
test('Registration','Register new client with valid data',
    $r['success']===true,
    "ID: ".($r['id']??'none'));

$r = callAPI('register', ['name'=>'Test User','email'=>$testEmail,'password'=>'Test@1234']);
test('Registration','Reject duplicate email registration',
    $r['success']===false,
    "Error: ".($r['error']??'none'));

$r = callAPI('register', ['name'=>'T','email'=>'bademail','password'=>'123']);
test('Registration','Reject invalid email format',
    $r['success']===false,
    "Error: ".($r['error']??'none'));

$r = callAPI('register', ['name'=>'Valid Name','email'=>'valid2@email.com','password'=>'nouppercase1']);
test('Registration','Reject password without uppercase letter',
    $r['success']===false,
    "Error: ".($r['error']??'none'));

$r = callAPI('register', ['name'=>'Valid Name','email'=>'valid3@email.com','password'=>'NoNumber!']);
test('Registration','Reject password without number',
    $r['success']===false,
    "Error: ".($r['error']??'none'));

// ════════════════════════════════════════════════════════════
// TEST GROUP 3: CRUD — Policies & Claims
// ════════════════════════════════════════════════════════════
printSection('TEST 3: CRUD Transactions');

// READ: Get client policies
$r = callAPI('get_policies', ['client_id'=>2]);
test('CRUD','Read: Fetch policies for client ID 2',
    $r['success']===true && isset($r['data']),
    "Count: ".count($r['data']??[]));

// READ: Get all claims
$r = callAPI('get_all_claims', []);
test('CRUD','Read: Fetch all claims (admin)',
    $r['success']===true && is_array($r['data']??null),
    "Count: ".count($r['data']??[]));

// CREATE: File a claim
$r = callAPI('file_claim', [
    'client_id'    => 2,
    'policy_id'    => 1,
    'incident_date'=> date('Y-m-d', strtotime('-5 days')),
    'description'  => 'Test claim: vehicle damage on provincial road.',
    'amount'       => 15000
]);
test('CRUD','Create: File a new insurance claim',
    $r['success']===true && !empty($r['claim_no']),
    "Claim No: ".($r['claim_no']??'none'));

$newClaimId = null;
if ($r['success']) {
    $allClaims = callAPI('get_all_claims', []);
    foreach ($allClaims['data']??[] as $cl) {
        if ($cl['claim_no'] === ($r['claim_no']??'')) { $newClaimId = $cl['id']; break; }
    }
}

// UPDATE: Update claim status
if ($newClaimId) {
    $r = callAPI('update_claim', ['id'=>$newClaimId,'status'=>'Pending','notes'=>'Automated test update']);
    test('CRUD','Update: Change claim status to Pending',
        $r['success']===true,
        "Message: ".($r['message']??'none'));

    $r = callAPI('update_claim', ['id'=>$newClaimId,'status'=>'Approved','notes'=>'Test approved']);
    test('CRUD','Update: Approve a claim',
        $r['success']===true,
        "Message: ".($r['message']??'none'));
} else {
    test('CRUD','Update: Change claim status', false, 'Skipped — no claim ID');
    test('CRUD','Update: Approve a claim',     false, 'Skipped — no claim ID');
}

// CREATE: Assign policy (admin)
$r = callAPI('assign_policy', [
    'client_id'  => 3,
    'type'       => 'Fire Insurance',
    'coverage'   => 'Residential — Automated Test',
    'premium'    => 9500,
    'effectivity'=> date('Y-m-d'),
    'expiry'     => date('Y-m-d', strtotime('+1 year')),
]);
test('CRUD','Create: Admin assigns new policy to client',
    $r['success']===true && !empty($r['policy_no']),
    "Policy No: ".($r['policy_no']??'none'));

// CREATE: Upload document record
$r = callAPI('upload_document', [
    'client_id'=>2,'claim_id'=>1,
    'filename'=>'test_document.pdf','filetype'=>'application/pdf','filesize'=>102400
]);
test('CRUD','Create: Upload document record',
    $r['success']===true,
    "ID: ".($r['id']??'none'));

// READ: Get documents
$r = callAPI('get_documents', ['client_id'=>2]);
test('CRUD','Read: Fetch uploaded documents for client',
    $r['success']===true && is_array($r['data']??null),
    "Count: ".count($r['data']??[]));

// ════════════════════════════════════════════════════════════
// TEST GROUP 4: Search & Filtering
// ════════════════════════════════════════════════════════════
printSection('TEST 4: Search & Filtering');

$r = callAPI('get_all_policies', ['search'=>'POL-2024']);
test('Search','Search policies by policy number prefix',
    $r['success']===true && count($r['data']??[])>0,
    "Results: ".count($r['data']??[]));

$r = callAPI('get_all_policies', ['type'=>'Motor Car']);
test('Search','Filter policies by type: Motor Car',
    $r['success']===true,
    "Results: ".count($r['data']??[]));

$r = callAPI('get_all_claims', ['status'=>'Approved']);
test('Search','Filter claims by status: Approved',
    $r['success']===true,
    "Results: ".count($r['data']??[]));

$r = callAPI('get_all_claims', ['search'=>'Maria']);
test('Search','Search claims by client name',
    $r['success']===true,
    "Results: ".count($r['data']??[]));

$r = callAPI('get_users', ['search'=>'juan']);
test('Search','Search clients by name (case-insensitive)',
    $r['success']===true,
    "Results: ".count($r['data']??[]));

$r = callAPI('get_all_policies', ['search'=>'XXXXNONEXISTENT99999']);
test('Search','Search returns empty for non-existent term',
    $r['success']===true && count($r['data']??[])==0,
    "Results: ".count($r['data']??[]));

// ════════════════════════════════════════════════════════════
// TEST GROUP 5: Report Generation
// ════════════════════════════════════════════════════════════
printSection('TEST 5: Report Generation');

$r = callAPI('get_report', ['from'=>date('Y').'-01-01','to'=>date('Y').'-12-31']);
test('Reports','Generate annual report',
    $r['success']===true && isset($r['report']['summary']),
    "Claims: ".($r['report']['summary']['total_claims']??'?'));

$hasKeys = isset($r['report']['summary']['total_claims'],
                 $r['report']['summary']['approved_claims'],
                 $r['report']['summary']['total_payout'],
                 $r['report']['summary']['active_policies']);
test('Reports','Report contains all required summary fields',
    $hasKeys,
    "Keys present: ".($hasKeys?'yes':'no'));

test('Reports','Report contains claims_by_type breakdown',
    isset($r['report']['claims_by_type']) && is_array($r['report']['claims_by_type']),
    "Types: ".count($r['report']['claims_by_type']??[]));

test('Reports','Report contains recent_claims list',
    isset($r['report']['recent_claims']) && is_array($r['report']['recent_claims']),
    "Recent: ".count($r['report']['recent_claims']??[]));

$r2 = callAPI('get_report', ['from'=>'2020-01-01','to'=>'2020-12-31']);
test('Reports','Report for past date range returns 0 claims (no data in 2020)',
    $r2['success']===true && ($r2['report']['summary']['total_claims']??-1)==0,
    "Claims: ".($r2['report']['summary']['total_claims']??'?'));

// ════════════════════════════════════════════════════════════
// TEST GROUP 6: Input Validation
// ════════════════════════════════════════════════════════════
printSection('TEST 6: Input Validation');

$r = callAPI('validate_form', ['form'=>'login','fields'=>['email'=>'bademail','password'=>'x']]);
test('Validation','Form validator rejects bad login email',
    $r['success']===false && isset($r['errors']['email']),
    "Email error: ".($r['errors']['email']??'none'));

$r = callAPI('validate_form', ['form'=>'claim','fields'=>['policy_id'=>'','incident_date'=>'','description'=>'short','amount'=>'-5']]);
test('Validation','Claim form validator catches all missing fields',
    $r['success']===false && count($r['errors']??[])>=3,
    "Errors: ".count($r['errors']??[]));

$r = callAPI('upload_document', ['client_id'=>2,'filename'=>'malware.exe','filetype'=>'application/exe','filesize'=>1000]);
test('Validation','Reject file upload with disallowed extension (.exe)',
    $r['success']===false,
    "Error: ".($r['error']??'none'));

$r = callAPI('upload_document', ['client_id'=>2,'filename'=>'big_file.pdf','filetype'=>'application/pdf','filesize'=>6*1024*1024]);
test('Validation','Reject file upload exceeding 5MB size limit',
    $r['success']===false,
    "Error: ".($r['error']??'none'));

$r = callAPI('file_claim', ['client_id'=>2,'policy_id'=>1,'incident_date'=>'2025-01-01','description'=>'short','amount'=>0]);
test('Validation','Reject claim with zero amount',
    $r['success']===false,
    "Error: ".($r['error']??'none'));

$r = callAPI('update_claim', ['id'=>1,'status'=>'HackedStatus','notes'=>'']);
test('Validation','Reject invalid claim status value',
    $r['success']===false,
    "Error: ".($r['error']??'none'));

// ════════════════════════════════════════════════════════════
// TEST GROUP 7: Error Handling
// ════════════════════════════════════════════════════════════
printSection('TEST 7: Error Handling');

$r = callAPI('nonexistent_action_xyz', []);
test('Error','Return error for unknown API action',
    $r['success']===false && !empty($r['error']),
    "Error: ".($r['error']??'none'));

$r = callAPI('get_policies', ['client_id'=>0]);
test('Error','get_policies with client_id=0 returns empty (not a crash)',
    isset($r['data']),
    "Data type: ".(is_array($r['data']??null)?'array':'none'));

$r = callAPI('send_message', ['client_id'=>2,'sender_role'=>'client','sender_name'=>'Test','message'=>'']);
test('Error','Reject sending empty message',
    $r['success']===false,
    "Error: ".($r['error']??'none'));

$r = callAPI('send_message', ['client_id'=>2,'sender_role'=>'client','sender_name'=>'Test','message'=>str_repeat('A',1001)]);
test('Error','Reject message exceeding 1000 character limit',
    $r['success']===false,
    "Error: ".($r['error']??'none'));

$r = callAPI('file_claim', ['client_id'=>2,'policy_id'=>999,'incident_date'=>date('Y-m-d'),'description'=>'Testing invalid policy ID reference.','amount'=>5000]);
test('Error','Reject claim filed with non-existent policy ID',
    $r['success']===false,
    "Error: ".($r['error']??'none'));

// ════════════════════════════════════════════════════════════
// TEST GROUP 8: Session Handling
// ════════════════════════════════════════════════════════════
printSection('TEST 8: Session Handling');

$r = callAPI('session_check', []);
test('Session','Session check endpoint responds correctly',
    isset($r['success'],$r['logged_in']),
    "Logged in: ".($r['logged_in']?'yes':'no'));

$r = callAPI('logout', []);
test('Session','Logout action returns success',
    $r['success']===true,
    "Success");

$r = callAPI('session_check', []);
test('Session','After logout, session is cleared',
    $r['success']===true && empty($r['session']['user_id']),
    "Session user_id: ".(isset($r['session']['user_id'])?$r['session']['user_id']:'(empty)'));

// Login and verify session
$r = callAPI('login', ['email'=>'maria@email.com','password'=>'Client@123']);
test('Session','Re-login establishes valid session',
    $r['success']===true && !empty($r['user']['id']),
    "User ID: ".($r['user']['id']??'none'));

// ════════════════════════════════════════════════════════════
// RESULTS SUMMARY
// ════════════════════════════════════════════════════════════
echo "\n\n" . str_repeat('═', 60) . "\n";
echo "  BETHELGEN PORTAL — AUTOMATED TEST RESULTS\n";
echo str_repeat('═', 60) . "\n\n";

foreach ($results as $group => $tests) {
    $gPass = count(array_filter($tests, fn($t)=>$t['passed']));
    $gTotal= count($tests);
    echo "  [$group] ($gPass/$gTotal passed)\n";
    foreach ($tests as $t) {
        $mark = $t['passed'] ? '✅' : '❌';
        printf("    %s  %-50s %s\n", $mark, $t['name'], $t['detail']);
    }
    echo "\n";
}

$pct = $totalPass + $totalFail > 0 ? round($totalPass/($totalPass+$totalFail)*100) : 0;
echo str_repeat('─', 60) . "\n";
printf("  TOTAL: %d passed, %d failed (%d%% pass rate)\n", $totalPass, $totalFail, $pct);
echo str_repeat('─', 60) . "\n";
if ($totalFail === 0) {
    echo "\n  🎉 All tests passed! System is working correctly.\n\n";
} else {
    echo "\n  ⚠️  Some tests failed. Check API server and database.\n\n";
}
