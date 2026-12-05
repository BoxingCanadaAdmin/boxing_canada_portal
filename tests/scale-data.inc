// Run by tests/scale_test.py through wpcli.php: 10,000 fictional members and 4,400 Locker records.
BCP_Store::wipe(); BCP_Store::import_dataset(json_decode(file_get_contents(BCP_DIR."data/demo-seed.json"), true)); BCP_Accounts::create_demo_logins();
global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient%bcp_%'");
$t = microtime(true); $wpdb->query('BEGIN');
$P = array('ON','QC','BC','AB','NS','MB');
for ($i = 0; $i < 10000; $i++) {
  $id = 'u-z' . $i; $role = $i % 7 === 0 ? 'coach' : 'boxer';
  $u = array('id'=>$id,'firstName'=>'Test'.$i,'lastName'=>'Person','role'=>$role,'gender'=>'M','dob'=>'2000-01-01','province'=>$P[$i%6],'email'=>"t$i@example.invalid",'membershipId'=>'BC-2026-'.(10000+$i),'status'=>'invited','selectedCoachIds'=>array('u-c1'),'club'=>'Club '.($i%80),'certs'=>new stdClass,'trackie'=>array('MEMBER #'=>"ON-2026-CH-M-$i-1",'MEMBERSHIP TYPE'=>$i%7===0?'Senior  Coach':'Senior','NSO EXPIRY'=>'2027-03-31'),'nccp'=>$i%7===0?(string)(5000000+$i):'');
  if ($i % 7 === 0) $u['roles'] = array('coach','boxer');
  BCP_Store::put('s_users', $id, $u);
}
for ($i = 0; $i < 4400; $i++) { $no = (string)(5000000+$i); BCP_Store::put('s_nccp', $no, array('no'=>$no,'firstName'=>'T','lastName'=>'P','region'=>'ON','modules'=>array(array('moduleId'=>'1','module'=>'Safe Sport Training','context'=>'General','date'=>'2025-01-01')),'events'=>array(),'certs'=>array('Inst-Beg'=>array('status'=>'certified','label'=>'Certified','level'=>'1','date'=>'2025-01-01','firstDate'=>'2024-01-01')))); }
$wpdb->query('COMMIT');
echo "loaded in ", round(microtime(true)-$t,1), "s; records ", BCP_Store::count(), "\n";
