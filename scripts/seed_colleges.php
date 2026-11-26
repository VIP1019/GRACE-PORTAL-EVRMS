<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../includes/bootstrap.php';

$colleges = [
    ['CCMS',   'College of Computing and Multimedia Studies (Main Campus, Daet)'],
    ['CAS',    'College of Arts and Sciences (Main Campus, Daet)'],
    ['CBPA',   'College of Business and Public Administration (Main Campus, Daet)'],
    ['COE',    'College of Engineering (Main Campus, Daet)'],
    ['GS',     'Graduate School (Main Campus, Daet)'],
    ['COED',   'College of Education (Abaño Campus, Daet)'],
    ['CFAST',  'College of Fisheries, Aquatic Sciences, and Technology (Mercedes Campus)'],
    ['CANR',   'College of Agriculture and Natural Resources (Labo Campus)'],
    ['CTT',    'College of Trades and Technology (Jose Panganiban Campus)'],
    ['RJACEC', 'Ret. Judge Antonio C. Entienza Campus (Sta. Elena)'],
];
foreach ($colleges as [$code, $name]) {
    q('INSERT INTO college (college_code,college_name,is_enabled) VALUES (?,?,1)
       ON DUPLICATE KEY UPDATE college_name=VALUES(college_name), is_enabled=1', [$code, $name]);
}

// Mark all existing programs inactive first, then activate/insert the exact official UCN programs
q('UPDATE program SET is_active=0');

$officialPrograms = [
    // COLLEGE OF COMPUTING AND MULTIMEDIA STUDIES (Main Campus)
    ['CCMS', 'Bachelor of Science in Information Technology'],
    ['CCMS', 'Bachelor of Science in Information Systems'],
    ['CCMS', 'Master in Information Technology'],

    // COLLEGE OF ARTS AND SCIENCES (Main Campus)
    ['CAS', 'Bachelor of Science in Development Communication'],
    ['CAS', 'Bachelor of Science in Applied Mathematics'],
    ['CAS', 'Bachelor of Science in Psychology'],
    ['CAS', 'Bachelor of Science in Biology'],
    ['CAS', 'Bachelor of Arts in English Language Studies'],
    ['CAS', 'Bachelor of Arts in History'],
    ['CAS', 'Bachelor of Arts in Sociology'],

    // COLLEGE OF BUSINESS AND PUBLIC ADMINISTRATION (Main Campus)
    ['CBPA', 'Bachelor of Public Administration'],
    ['CBPA', 'Bachelor of Science in Hospitality Management'],
    ['CBPA', 'Bachelor of Science in Accountancy'],
    ['CBPA', 'Bachelor of Science in Office Administration'],
    ['CBPA', 'Bachelor of Science in Entrepreneurship'],
    ['CBPA', 'Bachelor of Science in Business Administration Major in Business Economics'],
    ['CBPA', 'Bachelor of Science in Business Administration Major in Marketing Management'],
    ['CBPA', 'Bachelor of Science in Business Administration Major in Human Resource Management'],
    ['CBPA', 'Bachelor of Science in Business Administration Major in Financial Management'],

    // COLLEGE OF ENGINEERING (Main Campus)
    ['COE', 'Bachelor of Science in Civil Engineering'],
    ['COE', 'Bachelor of Science in Electrical Engineering'],
    ['COE', 'Bachelor of Science in Mechanical Engineering'],

    // GRADUATE SCHOOL (Main Campus)
    ['GS', 'Doctor in Business Administration'],
    ['GS', 'Doctor of Public Administration'],
    ['GS', 'Doctor of Education'],
    ['GS', 'Master in Business Administration'],
    ['GS', 'Master in Public Administration'],
    ['GS', 'Master in Management Major in Educational Planning and Management'],
    ['GS', 'Master in Management Major in Human Resource Management'],
    ['GS', 'Master of Arts in Education Major in Educational Leadership and Management'],
    ['GS', 'Master of Arts in Education Major in Teaching Filipino Language'],

    // COLLEGE OF EDUCATION (Abaño Campus)
    ['COED', 'Bachelor of Secondary Education Major in English'],
    ['COED', 'Bachelor of Secondary Education Major in Filipino'],
    ['COED', 'Bachelor of Secondary Education Major in Mathematics'],
    ['COED', 'Bachelor of Secondary Education Major in Science'],
    ['COED', 'Bachelor of Secondary Education Major in Social Studies'],
    ['COED', 'Bachelor of Elementary Education'],
    ['COED', 'Bachelor of Technology and Livelihood Education'],
    ['COED', 'Bachelor of Physical Education'],

    // COLLEGE OF FISHERIES, AQUATIC SCIENCES, AND TECHNOLOGY (Mercedes Campus)
    ['CFAST', 'Bachelor of Science in Fisheries'],

    // COLLEGE OF AGRICULTURE AND NATURAL RESOURCES (Labo Campus)
    ['CANR', 'Bachelor of Science in Agriculture Major in Crop Science'],
    ['CANR', 'Bachelor of Science in Agriculture Major in Animal Science'],
    ['CANR', 'Bachelor of Science in Environmental Science'],
    ['CANR', 'Bachelor of Science in Agricultural and Biosystems Engineering'],
    ['CANR', 'Bachelor of Agricultural Technology'],

    // COLLEGE OF TRADES AND TECHNOLOGY (Jose Panganiban Campus)
    ['CTT', 'Bachelor of Technical-Vocational Teacher Education Major in Garments and Fashion Design'],
    ['CTT', 'Bachelor of Technical-Vocational Teacher Education Major in Food and Service Management'],
    ['CTT', 'Bachelor of Technical-Vocational Teacher Education Major in Automotive Technology'],
    ['CTT', 'Bachelor of Technical-Vocational Teacher Education Major in Electrical Technology'],
    ['CTT', 'Bachelor of Science in Industrial Technology Major in Electrical Technology'],
    ['CTT', 'Bachelor of Science in Industrial Technology Major in Computer Technology'],
    ['CTT', 'Bachelor of Science in Industrial Technology Major in Electronics Technology'],

    // RET. JUDGE ANTONIO C. ENTIENZA CAMPUS (Santa Elena Campus)
    ['RJACEC', 'Bachelor of Secondary Education Major in English'],
    ['RJACEC', 'Bachelor of Secondary Education Major in Mathematics'],
    ['RJACEC', 'Bachelor of Elementary Education'],
    ['RJACEC', 'Bachelor of Science in Entrepreneurship'],
];

foreach ($officialPrograms as [$code, $pname]) {
    $cid = (int)q('SELECT college_id FROM college WHERE college_code=?', [$code])->fetchColumn();
    if ($cid) {
        q('INSERT INTO program (college_id,program_name,is_active) VALUES (?,?,1)
           ON DUPLICATE KEY UPDATE is_active=1', [$cid, $pname]);
    }
}

// Re-point any volunteer currently attached to an inactive program of CCMS to BSIT
$bsitId = (int)q('SELECT program_id FROM program WHERE program_name="Bachelor of Science in Information Technology" LIMIT 1')->fetchColumn();
if ($bsitId) {
    q('UPDATE volunteer v JOIN program p ON p.program_id=v.program_id SET v.program_id=? WHERE p.is_active=0 AND v.college_id=(SELECT college_id FROM college WHERE college_code="CCMS")', [$bsitId]);
}
// Delete unused inactive placeholder programs
q('DELETE FROM program WHERE is_active=0 AND program_id NOT IN (SELECT DISTINCT IFNULL(program_id,0) FROM volunteer)');

foreach (q('SELECT c.college_code, p.program_name FROM program p JOIN college c ON c.college_id=p.college_id WHERE p.is_active=1 ORDER BY c.college_id, p.program_name')->fetchAll() as $r) {
    echo "{$r['college_code']} => {$r['program_name']}\n";
}
