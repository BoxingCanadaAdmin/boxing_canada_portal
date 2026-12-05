// Run by tests/memory_test.py through wpcli.php: a portal the size of the live one (about 61 MB of records).
BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();
global $wpdb; $wpdb->query('BEGIN');
$fields = array(); for ($k = 0; $k < 95; $k++) $fields['TRACKIE FIELD NUMBER ' . $k] = str_repeat('x', 18) . $k;
for ($i = 0; $i < 6000; $i++) {
  $id = 'u-z' . $i;
  $t = $fields; $t['MEMBER #'] = "ON-2026-CH-M-$i-1"; $t['MEMBERSHIP TYPE'] = 'Senior'; $t['NSO EXPIRY'] = '2027-03-31';
  BCP_Store::put('s_users', $id, array('id'=>$id,'firstName'=>'Test'.$i,'lastName'=>'Person','role'=>'boxer','gender'=>'M','dob'=>'2000-01-01','province'=>'ON','email'=>"t$i@example.invalid",'membershipId'=>'BC-2026-'.(10000+$i),'status'=>'invited','selectedCoachIds'=>array(),'club'=>'Club '.($i%80),'certs'=>new stdClass,'trackie'=>$t,'activation'=>array('code'=>'ABCDEFGH','sentAt'=>'2026-12-04')));
}
$mods = array(); for ($k = 0; $k < 12; $k++) $mods[] = array('moduleId'=>(string)$k,'module'=>'Some NCCP multi-sport module name '.$k,'context'=>'General','date'=>'2025-01-01');
for ($i = 0; $i < 4438; $i++) { $no = (string)(5000000+$i); BCP_Store::put('s_nccp', $no, array('no'=>$no,'firstName'=>'T','lastName'=>'P','region'=>'ON','modules'=>$mods,'events'=>array_slice($mods,0,4),'certs'=>array('Inst-Beg'=>array('status'=>'certified','label'=>'Certified','level'=>'1','date'=>'2025-01-01','firstDate'=>'2024-01-01')))); }
$html = str_repeat('<p>Welcome to Boxing Canada. Activate your portal account with this code.</p>', 120);
for ($i = 0; $i < 1400; $i++) BCP_Store::put('s_outbox', 'ob-'.$i, array('id'=>'ob-'.$i,'kind'=>'activation','to'=>"t$i@example.invalid",'userId'=>'u-z'.$i,'subject'=>'Welcome','body'=>'Hi','html'=>$html,'text'=>strip_tags($html)));
$wpdb->query('COMMIT');
echo BCP_Store::count(), " records, ", round($wpdb->get_var("SELECT SUM(LENGTH(data)) FROM ".BCP_Store::table())/1048576,1), " MB of JSON\n";
