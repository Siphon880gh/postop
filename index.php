<?php
declare(strict_types=1);

/* Skin Wound Clinical Viewer — dependency-free, file-backed demo. */
const APP_NAME = 'Skin Wound Clinical Viewer';
const DEFAULT_PATIENT_ID = 'sample-patient';
const MAX_UPLOAD = 15728640;
$root = getenv('POSTOP_STORAGE_DIR') ?: __DIR__ . '/storage';
$patientId=(string)($_GET['patient']??$_POST['patient']??DEFAULT_PATIENT_ID);
if(!safe_id($patientId))fail('Patient record not found.',404);
$patientDir = $root . '/patients/' . $patientId;
$dataFile = $patientDir . '/record.json';
$accountFile = $root . '/account.json';

function fail(string $message, int $status = 400): void { http_response_code($status); header('Content-Type: text/plain; charset=utf-8'); exit($message); }
function safe_id(string $value): bool { return (bool)preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/', $value); }
function new_id(string $prefix): string { return $prefix . '-' . strtolower(bin2hex(random_bytes(6))); }
function h($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function active_patient_id(): string { global $patientId; return $patientId; }
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool {
        return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}
if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}
function now(): string { return gmdate('c'); }
function atomic_write(string $path, array $data): void {
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) fail('Storage directory could not be created.', 500);
    if (!is_writable($dir)) fail('Storage directory is not writable. Check POSTOP_STORAGE_DIR permissions.', 500);
    $tmp = tempnam($dir, '.write-');
    if ($tmp === false) fail('Could not prepare an atomic record write.', 500);
    $fp = fopen($tmp, 'wb');
    if (!$fp) fail('Could not open the temporary record.', 500);
    try {
        if (!flock($fp, LOCK_EX) || fwrite($fp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n") === false || !fflush($fp)) fail('Could not safely write the record.', 500);
        flock($fp, LOCK_UN); fclose($fp); $fp = null;
        if (!rename($tmp, $path)) fail('Could not commit the record.', 500);
        chmod($path, 0660);
    } finally { if (is_resource($fp)) fclose($fp); if (is_file($tmp)) unlink($tmp); }
}
function placeholder(string $serial): string { return '<svg xmlns="http://www.w3.org/2000/svg" width="960" height="720" viewBox="0 0 960 720"><rect width="960" height="720" fill="#07090b"/><text x="480" y="365" text-anchor="middle" fill="white" font-family="system-ui,sans-serif" font-size="64">'.htmlspecialchars($serial, ENT_XML1).'</text></svg>'; }
function demo_generated_photo_map(): array {
    return [
        'photo-seeded-baseline'=>'lateral-baseline.png',
        'photo-seeded-day-9-front'=>'lateral-day9-front.png',
        'photo-seeded-day-9-side'=>'lateral-day9-side.png',
        'photo-seeded-day-7'=>'lateral-day7-progress.png',
        'photo-seeded-day-5-front'=>'lateral-day5-front.png',
        'photo-seeded-day-5-side'=>'lateral-day5-side.png',
        'photo-seeded-donor-day-5'=>'donor-day5-posterior.png',
        'photo-seeded-day-3'=>'lateral-day3-progress.png',
        'photo-seeded-prior-date'=>'lateral-day2-progress.png',
        'photo-1'=>'lateral-day1-shot1.png',
        'photo-2'=>'lateral-day1-shot2.png',
        'photo-3'=>'lateral-day1-shot3.png',
    ];
}
function demo_generated_source(string $filename): ?string {
    if($filename==='')return null;
    $path=__DIR__.'/pipe/'.$filename;
    return is_file($path)?$path:null;
}
function generic_avatar_name(string $gender): string {
    return strcasecmp($gender,'male')===0?'IMG-AVATAR-MALE.png':'IMG-AVATAR-FEMALE.png';
}
function seeded_demo_photo(string $patientDir,string $libraryId,string $woundId,string $date,string $id,string $serial,string $angle,string $caption,int $order): array {
    $slug=trim(preg_replace('/[^a-z0-9]+/','-',strtolower($angle)),'-')?:'shot';
    $src=demo_generated_source(demo_generated_photo_map()[$id]??'');
    $ext=$src?'png':'svg';
    $name=sprintf('%02d-%s-%s.%s',$order,$slug,$id,$ext);
    $dir="$patientDir/libraries/$libraryId/wounds/$woundId/$date";
    if(!is_dir($dir)&&!mkdir($dir,0770,true))fail('Could not create seeded photo storage.',500);
    $path="$dir/$name";
    if(!is_file($path)){
        $ok=$src?copy($src,$path):file_put_contents($path,placeholder($serial))!==false;
        if(!$ok)fail('Could not create a seeded demo photo.',500);
    }
    return ['id'=>$id,'angle'=>$angle,'caption'=>$caption,'created_at'=>now(),'sort_order'=>$order,'filename'=>$name,'mime'=>$ext==='png'?'image/png':'image/svg+xml','bytes'=>filesize($path)];
}
function replace_generated_demo_photo(string $patientDir,string $libraryId,string $woundId,string $date,array &$photo,string $sourceName): bool {
    $src=demo_generated_source($sourceName);
    if($src===null)return false;
    $filename=(string)($photo['filename']??'');
    $pngName=(string)preg_replace('/\.[A-Za-z0-9]+$/','.png',$filename);
    if($pngName===''||$pngName==='.png')return false;
    $dir="$patientDir/libraries/$libraryId/wounds/$woundId/$date";
    if(!is_dir($dir)&&!mkdir($dir,0770,true)&&!is_dir($dir))return false;
    $dest="$dir/$pngName";
    $bytes=filesize($src);
    if(is_file($dest)&&filesize($dest)===$bytes&&($photo['mime']??'')==='image/png'&&$filename===$pngName&&(int)($photo['bytes']??0)===$bytes)return false;
    if(!copy($src,$dest))return false;
    if($filename!==$pngName&&is_file("$dir/$filename"))unlink("$dir/$filename");
    $photo['filename']=$pngName;
    $photo['mime']='image/png';
    $photo['bytes']=filesize($dest);
    return true;
}
function restore_prior_demo_photo(string $patientDir,array &$library,array &$wound,string $sourceName): bool {
    if(demo_generated_source($sourceName)===null)return false;
    $base="$patientDir/libraries/{$library['id']}/wounds/{$wound['id']}";
    $date=null;
    if(is_dir($base)){
        foreach(scandir($base)?:[] as $entry){
            if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$entry))continue;
            foreach(scandir("$base/$entry")?:[] as $file){
                if(str_contains($file,'photo-seeded-prior-date')){$date=$entry;break 2;}
            }
        }
    }
    if($date===null)return false;
    $wound['updates'][$date]??=['photos'=>[]];
    foreach($wound['updates'][$date]['photos'] as $existing)if(($existing['id']??'')==='photo-seeded-prior-date')return false;
    $order=count($wound['updates'][$date]['photos'])+1;
    $photo=seeded_demo_photo($patientDir,$library['id'],$wound['id'],$date,'photo-seeded-prior-date','IMG-4D2A71','Progress check','Seeded prior-day reference image',$order);
    $wound['updates'][$date]['photos'][]=$photo;
    foreach(scandir("$base/$date")?:[] as $file){
        if($file==='.'||$file==='..'||$file===$photo['filename']||!str_contains($file,'photo-seeded-prior-date'))continue;
        if(is_file("$base/$date/$file"))unlink("$base/$date/$file");
    }
    return true;
}
function install_generated_demo_photos(array &$data,string $patientDir): bool {
    if((string)($data['patient']['id']??'')!==DEFAULT_PATIENT_ID)return false;
    $map=demo_generated_photo_map();
    $changed=false;
    $seen=[];
    foreach($data['libraries'] as &$library){
        if(($library['id']??'')!=='left-heel')continue;
        $libChanged=false;
        foreach($library['wounds'] as &$wound){
            if(!is_array($wound['updates']??null))continue;
            foreach($wound['updates'] as $date=>&$update){
                if(!is_array($update['photos']??null))continue;
                foreach($update['photos'] as &$photo){
                    $id=(string)($photo['id']??'');
                    $seen[$id]=true;
                    if(!isset($map[$id]))continue;
                    if(replace_generated_demo_photo($patientDir,(string)$library['id'],(string)$wound['id'],(string)$date,$photo,$map[$id])){$changed=true;$libChanged=true;}
                }
                unset($photo);
            }
            unset($update);
            if(!isset($seen['photo-seeded-prior-date'])&&($wound['id']??'')==='lateral-incision'&&restore_prior_demo_photo($patientDir,$library,$wound,$map['photo-seeded-prior-date'])){
                $seen['photo-seeded-prior-date']=true;$changed=true;$libChanged=true;
            }
        }
        unset($wound);
        if($libChanged)$library['revision']=($library['revision']??0)+1;
        break;
    }
    unset($library);
    return $changed;
}
function seed(string $dataFile, string $patientDir): void {
    if (is_file($dataFile)) return;
    $today = new DateTimeImmutable('today'); $start = $today->modify('-12 days'); $partial = $today->modify('-2 days')->format('Y-m-d'); $complete = $today->modify('-1 day')->format('Y-m-d');
    $serials = ['IMG-7F3C92','IMG-A91D40','IMG-2B81EF']; $photos=[];
    foreach ($serials as $i=>$serial) $photos[]=seeded_demo_photo($patientDir,'left-heel','lateral-incision',$complete,'photo-'.($i+1),$serial,'','Seeded reference image',$i+1);
    $priorPhotos=[seeded_demo_photo($patientDir,'left-heel','lateral-incision',$partial,'photo-seeded-prior-date','IMG-4D2A71','Progress check','Seeded prior-day reference image',1)];
    $data=['patient'=>['id'=>DEFAULT_PATIENT_ID,'name'=>'Sample Patient','account_number'=>'A-10042','age'=>64,'weight_kg'=>78.2,'gender'=>'Female','diagnosis'=>'Postoperative left heel wound with posterior heel donor site','avatar'=>'IMG-AVATAR-FEMALE.png'],'seed_version'=>4,'revision'=>1,'libraries'=>[
      ['id'=>'left-heel','name'=>'Left Heel Post-op Recovery','type'=>'Postoperative Wound','custom_type'=>'','start_date'=>$start->format('Y-m-d'),'description'=>'Track recovery milestones and dressing observations.','revision'=>1,'notes'=>[['id'=>'note-lib-1','text'=>'Review progress at each dressing change.','created_at'=>now()]],'day_notes'=>[$partial=>[['id'=>'note-day-1','text'=>'Patient reported improved comfort.','created_at'=>now()]]],'wounds'=>[
        ['id'=>'lateral-incision','name'=>'Lateral incision','location'=>'Left lateral heel','active'=>true,'notes'=>[],'day_notes'=>[$partial=>[['id'=>'note-wound-1','text'=>'Observe incision edge and surrounding skin.','created_at'=>now()]]],'updates'=>[$partial=>['note'=>'Dressing changed; prior progress image available.','photos'=>$priorPhotos],$complete=>['note'=>'Routine progress image set.','photos'=>$photos]]],
        ['id'=>'donor-site','name'=>'Donor site','location'=>'Posterior heel','active'=>true,'notes'=>[],'day_notes'=>[],'updates'=>[$complete=>['note'=>'Clean and dry.','photos'=>[]]]]
      ]],
      ['id'=>'mole-monitor','name'=>'Mole Monitoring','type'=>'Mole Monitoring','custom_type'=>'','start_date'=>$today->modify('-20 days')->format('Y-m-d'),'description'=>'Demo longitudinal comparison library.','revision'=>1,'notes'=>[],'day_notes'=>[],'wounds'=>[['id'=>'medial-site','name'=>'Medial site','location'=>'Left ankle','active'=>true,'notes'=>[],'day_notes'=>[],'updates'=>[]]]]
    ]];
    seed_demo_photo_dates($data,$patientDir);
    seed_demo_prefixed_notes($data,$patientDir);
    atomic_write($dataFile,$data);
}
function seed_demo_photo_dates(array &$data,string $patientDir): bool {
    if((string)($data['patient']['id']??'')!==DEFAULT_PATIENT_ID)return false;
    $today=new DateTimeImmutable('today');
    $dates=[
        ['offset'=>-11,'wound'=>'lateral-incision','id'=>'photo-seeded-baseline','serial'=>'IMG-10C8A3','angle'=>'Baseline','caption'=>'Initial postoperative reference image.'],
        ['offset'=>-9,'wound'=>'lateral-incision','id'=>'photo-seeded-day-9-front','serial'=>'IMG-5E72B1','angle'=>'Front','caption'=>'Healing progress reference image.'],
        ['offset'=>-9,'wound'=>'lateral-incision','id'=>'photo-seeded-day-9-side','serial'=>'IMG-91F4D0','angle'=>'Side','caption'=>'Healing progress reference image.'],
        ['offset'=>-7,'wound'=>'lateral-incision','id'=>'photo-seeded-day-7','serial'=>'IMG-3A6E9C','angle'=>'Progress check','caption'=>'Dressing-change reference image.'],
        ['offset'=>-5,'wound'=>'lateral-incision','id'=>'photo-seeded-day-5-front','serial'=>'IMG-C8472E','angle'=>'Front','caption'=>'Mid-recovery reference image.'],
        ['offset'=>-5,'wound'=>'lateral-incision','id'=>'photo-seeded-day-5-side','serial'=>'IMG-64B9F5','angle'=>'Side','caption'=>'Mid-recovery reference image.'],
        ['offset'=>-5,'wound'=>'donor-site','id'=>'photo-seeded-donor-day-5','serial'=>'IMG-D8A51F','angle'=>'Posterior','caption'=>'Donor-site progress reference image.'],
        ['offset'=>-3,'wound'=>'lateral-incision','id'=>'photo-seeded-day-3','serial'=>'IMG-2F7C68','angle'=>'Progress check','caption'=>'Latest dressing-change reference image.'],
    ];
    $changed=false;
    foreach($data['libraries'] as &$library){
        if(($library['id']??'')!=='left-heel')continue;
        foreach($dates as $entry){
            $date=$today->modify($entry['offset'].' days')->format('Y-m-d');
            if($date<(string)($library['start_date']??''))continue;
            foreach($library['wounds'] as &$wound){
                if(($wound['id']??'')!==$entry['wound'])continue;
                $wound['updates'][$date]??=['photos'=>[]];
                $exists=false;
                foreach($wound['updates'][$date]['photos'] as $photo)if(($photo['id']??'')===$entry['id']){$exists=true;break;}
                if(!$exists){
                    $order=count($wound['updates'][$date]['photos'])+1;
                    $wound['updates'][$date]['photos'][]=seeded_demo_photo($patientDir,$library['id'],$wound['id'],$date,$entry['id'],$entry['serial'],$entry['angle'],$entry['caption'],$order);
                    $changed=true;
                }
                break;
            }
            unset($wound);
        }
        if($changed)$library['revision']=($library['revision']??0)+1;
        break;
    }
    unset($library);
    return $changed;
}
function seed_demo_prefixed_notes(array &$data,string $patientDir): bool {
    if((string)($data['patient']['id']??'')!==DEFAULT_PATIENT_ID)return false;
    $today=new DateTimeImmutable('today');
    $entries=[
        ['offset'=>-11,'wound'=>'lateral-incision','id'=>'note-concern-1','text'=>'CONCERN: New redness along the proximal incision edge.','photo'=>['id'=>'photo-seeded-concern-1','serial'=>'IMG-C0NC01','angle'=>'Concern check','caption'=>'Reference image for a concern note.']],
        ['offset'=>-9,'wound'=>'lateral-incision','id'=>'note-change-1','text'=>'CHANGE: Wound edges are closer together than on the prior photo day.','photo'=>['id'=>'photo-seeded-change-1','serial'=>'IMG-C4A001','angle'=>'Change check','caption'=>'Reference image for a change-in-wound note.']],
        ['offset'=>-7,'wound'=>'lateral-incision','id'=>'note-concern-2','text'=>'CONCERN: Increased tenderness reported when the dressing was removed.','photo'=>['id'=>'photo-seeded-concern-2','serial'=>'IMG-C0NC02','angle'=>'Concern check','caption'=>'Reference image for a concern note.']],
        ['offset'=>-5,'wound'=>'lateral-incision','id'=>'note-change-2','text'=>'CHANGE: The wound bed is smaller, with less drainage and drier surrounding skin than the last dressing change.','photo'=>['id'=>'photo-seeded-change-2','serial'=>'IMG-C4A002','angle'=>'Change check','caption'=>'Reference image for a change-in-wound note.']],
        ['offset'=>-5,'wound'=>'donor-site','id'=>'note-change-3','text'=>'CHANGE: Donor-site wound is smaller and less moist than the earlier photo.','photo'=>['id'=>'photo-seeded-change-3','serial'=>'IMG-C4A003','angle'=>'Posterior','caption'=>'Reference image for a change-in-wound note.']],
        ['offset'=>-3,'wound'=>'lateral-incision','id'=>'note-concern-3','text'=>'CONCERN: A small open area remains at the distal tip of the incision.','photo'=>['id'=>'photo-seeded-concern-3','serial'=>'IMG-C0NC03','angle'=>'Concern check','caption'=>'Reference image for a concern note.']],
    ];
    $changed=false;
    foreach($data['libraries'] as &$library){
        if(($library['id']??'')!=='left-heel')continue;
        foreach($entries as $entry){
            $date=$today->modify($entry['offset'].' days')->format('Y-m-d');
            if($date<(string)($library['start_date']??''))continue;
            foreach($library['wounds'] as &$wound){
                if(($wound['id']??'')!==$entry['wound'])continue;
                $wound['updates'][$date]??=['photos'=>[]];
                if(empty($wound['updates'][$date]['photos'])){
                    $photo=$entry['photo'];
                    $wound['updates'][$date]['photos'][]=seeded_demo_photo($patientDir,$library['id'],$wound['id'],$date,$photo['id'],$photo['serial'],$photo['angle'],$photo['caption'],1);
                    $changed=true;
                }
                if(!is_array($wound['day_notes']??null))$wound['day_notes']=[];
                $wound['day_notes'][$date]??=[];
                $exists=false;
                foreach($wound['day_notes'][$date] as $note){
                    if(($note['id']??'')===$entry['id']||trim((string)($note['text']??''))===$entry['text']){$exists=true;break;}
                }
                if(!$exists){
                    $wound['day_notes'][$date][]=['id'=>$entry['id'],'text'=>$entry['text'],'created_at'=>now()];
                    $changed=true;
                }
                break;
            }
            unset($wound);
        }
        if($changed)$library['revision']=($library['revision']??0)+1;
        break;
    }
    unset($library);
    return $changed;
}
function ensure_demo_photo_dates(string $dataFile,string $patientDir): void {
    $raw=@file_get_contents($dataFile);$data=$raw===false?null:json_decode($raw,true);
    if(!is_array($data)||(string)($data['patient']['id']??'')!==DEFAULT_PATIENT_ID)return;
    $version=(int)($data['seed_version']??1);
    $changed=seed_demo_photo_dates($data,$patientDir);
    if($version<4&&seed_demo_prefixed_notes($data,$patientDir))$changed=true;
    if(install_generated_demo_photos($data,$patientDir))$changed=true;
    if(!$changed&&$version>=4)return;
    $data['revision']=($data['revision']??0)+1;$data['seed_version']=4;atomic_write($dataFile,$data);
}
function pipeline_in_dir(): string { return __DIR__.'/pipeline-in'; }
function pipeline_list_dirs(string $path): array {
    $dirs=[];
    if(!is_dir($path))return $dirs;
    foreach(scandir($path)?:[] as $entry){
        if($entry==='.'||$entry==='..'||str_starts_with($entry,'.'))continue;
        if(is_dir($path.'/'.$entry))$dirs[]=$entry;
    }
    sort($dirs,SORT_NATURAL|SORT_FLAG_CASE);
    return $dirs;
}
function pipeline_list_photos(string $path): array {
    $files=[];
    if(!is_dir($path))return $files;
    foreach(scandir($path)?:[] as $entry){
        if($entry==='.'||$entry==='..'||str_starts_with($entry,'.'))continue;
        if(!is_file($path.'/'.$entry)||!preg_match('/\.(jpe?g|png|webp)$/i',$entry))continue;
        $files[]=$entry;
    }
    natcasesort($files);
    return array_values($files);
}
function pipeline_photo_labels(string $filename): array {
    $base=(string)pathinfo($filename,PATHINFO_FILENAME);
    if(preg_match('/^IMG[_-]?\d+$/i',$base))return ['angle'=>'','caption'=>''];
    if(preg_match('/^(.*)-([a-z])$/i',$base,$m))return ['angle'=>strtoupper($m[2]),'caption'=>ucwords(strtolower(str_replace(['-','_'],' ',$base)))];
    return ['angle'=>'','caption'=>ucwords(strtolower(str_replace(['-','_'],' ',$base)))];
}
function pipeline_capture_date(string $path,string $fallback): string {
    if(function_exists('exif_read_data')){
        $exif=@exif_read_data($path);
        if(is_array($exif)){
            $dt=(string)($exif['DateTimeOriginal']??$exif['DateTime']??'');
            if(preg_match('/^(\d{4}):(\d{2}):(\d{2})/',$dt,$m))return $m[1].'-'.$m[2].'-'.$m[3];
        }
    }
    return $fallback;
}
function pipeline_slug_id(string $slug,string $prefix): string {
    $slug=str_replace('postup-','postop-',$slug);
    $id=trim((string)preg_replace('/[^a-z0-9]+/','-',strtolower($slug)),'-');
    if($id===''||!safe_id($id))$id=$prefix.'-'.substr(sha1($slug),0,8);
    return $id;
}
function pipeline_guess_type(string $id): string {
    $hay=str_replace('-',' ',$id);
    if(preg_match('/wound|postop|incision/',$hay))return 'Postoperative Wound';
    if(preg_match('/mole|shave|bx|lesion/',$hay))return 'Mole Monitoring';
    if(preg_match('/pressure/',$hay))return 'Pressure Injury';
    return 'Custom';
}
function pipeline_library_meta(string $id,array $spec): array {
    $name=trim((string)($spec['name']??''))?:ucwords(str_replace('-',' ',$id));
    $allowed=['Pressure Injury','Mole Monitoring','Postoperative Wound','Custom'];
    $type=(string)($spec['type']??'');
    if(!in_array($type,$allowed,true))$type=pipeline_guess_type($id);
    $custom=trim((string)($spec['custom_type']??''));
    if($type==='Custom'&&$custom==='')$custom=$name;
    return ['id'=>$id,'name'=>$name,'type'=>$type,'custom_type'=>$type==='Custom'?$custom:'','start_date'=>'','description'=>trim((string)($spec['description']??'')),'revision'=>1,'notes'=>[],'day_notes'=>[],'wounds'=>[]];
}
function pipeline_library_spec(string $id,array $manifest): array {
    $all=is_array($manifest['libraries']??null)?$manifest['libraries']:[];
    $spec=is_array($all[$id]??null)?$all[$id]:[];
    return pipeline_library_meta($id,$spec);
}
function pipeline_wound_meta(string $slug,array $manifest): array {
    $slug=str_replace('postup-','postop-',$slug);
    $known=is_array($manifest['wounds']??null)?$manifest['wounds']:[];
    $spec=is_array($known[$slug]??null)?$known[$slug]:[];
    $id=trim((string)($spec['id']??''));
    if($id===''||!safe_id($id))$id=pipeline_slug_id($slug,'wound');
    $name=trim((string)($spec['name']??''))?:ucwords(str_replace('-',' ',$id));
    $location=trim((string)($spec['location']??''))?:$name;
    return ['id'=>$id,'name'=>$name,'location'=>$location];
}
function pipeline_wound_index(array &$library,array $meta): int {
    foreach($library['wounds'] as $i=>$wound)if(($wound['id']??'')===$meta['id'])return $i;
    $library['wounds'][]=['id'=>$meta['id'],'name'=>$meta['name'],'location'=>$meta['location'],'active'=>true,'notes'=>[],'day_notes'=>[],'updates'=>[]];
    return count($library['wounds'])-1;
}
function pipeline_photo_id(string $wound,string $date,string $filename): string {
    $file=trim((string)preg_replace('/[^a-z0-9]+/','-',strtolower((string)pathinfo($filename,PATHINFO_FILENAME))),'-');
    $id=trim((string)preg_replace('/-+/','-','photo-'.$wound.'-'.str_replace('-','',$date).'-'.$file),'-');
    if(strlen($id)>64)$id=rtrim(substr($id,0,64),'-');
    return $id!==''&&safe_id($id)?$id:'photo-'.substr(sha1($wound.$date.$filename),0,12);
}
function import_pipeline_photo(string $source,string $destDir,string $photoId,int $order,string $angle,string $caption): array {
    if(!is_dir($destDir)&&!mkdir($destDir,0770,true)&&!is_dir($destDir))fail('Could not create imported photo storage.',500);
    $info=@getimagesize($source);
    $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    if(!$info||!isset($types[$info['mime']]))fail('Pipeline photo must be a valid JPEG, PNG, or WebP image.');
    $ext=$types[$info['mime']];
    $slug=trim(preg_replace('/[^a-z0-9]+/','-',strtolower($angle)),'-')?:'shot';
    $filename=sprintf('%02d-%s-%s.%s',$order,$slug,$photoId,$ext);
    $path="$destDir/$filename";
    if(!copy($source,$path))fail('Could not create imported photo.',500);
    return ['id'=>$photoId,'angle'=>$angle,'caption'=>$caption,'created_at'=>now(),'sort_order'=>$order,'filename'=>$filename,'mime'=>$info['mime'],'bytes'=>filesize($path)];
}
function pipeline_import_wound_photos(array &$library,string $woundDir,string $woundSlug,string $updateDate,string $patientDir,array $manifest): void {
    $files=pipeline_list_photos($woundDir);
    if(!$files)return;
    $meta=pipeline_wound_meta($woundSlug,$manifest);
    $wi=pipeline_wound_index($library,$meta);
    $library['wounds'][$wi]['updates'][$updateDate]??=['photos'=>[]];
    $order=count($library['wounds'][$wi]['updates'][$updateDate]['photos']);
    $dest="$patientDir/libraries/{$library['id']}/wounds/{$meta['id']}/$updateDate";
    foreach($files as $file){
        $order++;
        $labels=pipeline_photo_labels($file);
        $photoId=pipeline_photo_id($meta['id'],$updateDate,$file);
        $library['wounds'][$wi]['updates'][$updateDate]['photos'][]=import_pipeline_photo($woundDir.'/'.$file,$dest,$photoId,$order,$labels['angle'],$labels['caption']);
    }
}
function pipeline_finalize_library(array $library): array {
    $dates=[];
    foreach($library['wounds'] as &$wound){
        if(is_array($wound['updates']??null))ksort($wound['updates']);
        foreach($wound['updates']??[] as $date=>$_)$dates[]=$date;
    }
    unset($wound);
    if($dates){sort($dates);$library['start_date']=$dates[0];}
    else $library['start_date']=gmdate('Y-m-d');
    return $library;
}
function pipeline_read_manifest(string $dir): ?array {
    $file="$dir/patient.json";
    if(!is_file($file))return null;
    $raw=@file_get_contents($file);
    $data=$raw===false?null:json_decode($raw,true);
    if(!is_array($data)||trim((string)($data['name']??''))==='')return null;
    return $data;
}
function pipeline_available_patients(): array {
    $out=[];
    foreach(pipeline_list_dirs(pipeline_in_dir()) as $id){
        if(!safe_id($id))continue;
        $manifest=pipeline_read_manifest(pipeline_in_dir().'/'.$id);
        if($manifest===null)continue;
        $out[]=['id'=>$id,'name'=>trim((string)$manifest['name'])];
    }
    return $out;
}
function pipeline_patient_from_manifest(string $id,array $manifest): array {
    $gender=trim((string)($manifest['gender']??'Female'))?:'Female';
    $avatar=trim((string)($manifest['avatar']??''));
    if($avatar==='')$avatar=generic_avatar_name($gender);
    return ['id'=>$id,'name'=>trim((string)$manifest['name']),'account_number'=>trim((string)($manifest['account_number']??'')),'age'=>(int)($manifest['age']??0),'height'=>trim((string)($manifest['height']??'')),'weight_kg'=>(float)($manifest['weight_kg']??0),'gender'=>$gender,'diagnosis'=>trim((string)($manifest['diagnosis']??'')),'avatar'=>$avatar];
}
function pipeline_note_list($value): array {
    if(is_string($value))return ($t=trim($value))===''?[]:[$t];
    if(!is_array($value))return [];
    $notes=[];
    foreach($value as $item){
        $text=is_string($item)?$item:(is_array($item)?(string)($item['text']??''):'');
        $text=trim($text);
        if($text!=='')$notes[]=$text;
    }
    return $notes;
}
function pipeline_apply_manifest_notes(array &$libraries,array $manifest): void {
    $dayNotes=is_array($manifest['day_notes']??null)?$manifest['day_notes']:[];
    $woundNotes=is_array($manifest['wound_notes']??null)?$manifest['wound_notes']:[];
    foreach($libraries as &$library){
        $libId=(string)($library['id']??'');
        if(!is_array($library['day_notes']??null))$library['day_notes']=[];
        foreach(($dayNotes[$libId]??[]) as $date=>$texts){
            if(!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date))continue;
            $library['day_notes'][$date]??=[];
            foreach(pipeline_note_list($texts) as $i=>$text)$library['day_notes'][$date][]=['id'=>'note-day-'.$libId.'-'.str_replace('-','',$date).'-'.$i,'text'=>$text,'created_at'=>now()];
        }
        foreach($library['wounds'] as &$wound){
            $woundId=(string)($wound['id']??'');
            $forWound=is_array($woundNotes[$libId][$woundId]??null)?$woundNotes[$libId][$woundId]:[];
            if(!$forWound)continue;
            if(!is_array($wound['day_notes']??null))$wound['day_notes']=[];
            foreach($forWound as $date=>$texts){
                if(!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date))continue;
                $wound['day_notes'][$date]??=[];
                foreach(pipeline_note_list($texts) as $i=>$text)$wound['day_notes'][$date][]=['id'=>'note-wound-'.$woundId.'-'.str_replace('-','',$date).'-'.$i,'text'=>$text,'created_at'=>now()];
            }
        }
        unset($wound);
    }
    unset($library);
}
function pipeline_capture_fallback(string $slug,array $manifest,string $photo): string {
    $dates=is_array($manifest['capture_dates']??null)?$manifest['capture_dates']:[];
    $slug=str_replace('postup-','postop-',$slug);
    $given=trim((string)($dates[$slug]??''));
    if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$given))return $given;
    $fromFile=pipeline_capture_date($photo,'');
    if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$fromFile))return $fromFile;
    $mtime=@filemtime($photo);
    return $mtime?gmdate('Y-m-d',$mtime):gmdate('Y-m-d');
}
function import_pipeline_patient(string $root,string $id): string {
    if(!safe_id($id))fail('Patient record not found.',404);
    $source=pipeline_in_dir().'/'.$id;
    $manifest=pipeline_read_manifest($source);
    if($manifest===null)fail('That photo pipeline has no patient file.',404);
    $patientDir="$root/patients/$id";
    $dataFile="$patientDir/record.json";
    if(is_file($dataFile))fail('That patient record already exists.',409);
    if(!is_dir($patientDir)&&!mkdir($patientDir,0770,true)&&!is_dir($patientDir))fail('Could not create patient storage.',500);
    $lock=fopen($patientDir.'/.import.lock','c');
    if($lock===false||!flock($lock,LOCK_EX))fail('Could not lock patient import.',500);
    try {
        if(is_file($dataFile))fail('That patient record already exists.',409);
        $patient=pipeline_patient_from_manifest($id,$manifest);
        $dated=trim((string)($manifest['dated_library']??'progress'));
        if(!safe_id($dated))$dated='progress';
        $libraries=[];
        foreach(pipeline_list_dirs($source) as $entry){
            $path="$source/$entry";
            if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$entry)){
                $libraries[$dated]??=pipeline_library_spec($dated,$manifest);
                foreach(pipeline_list_dirs($path) as $woundSlug)pipeline_import_wound_photos($libraries[$dated],$path.'/'.$woundSlug,$woundSlug,$entry,$patientDir,$manifest);
                continue;
            }
            $libId=pipeline_slug_id($entry,'library');
            $libraries[$libId]??=pipeline_library_spec($libId,$manifest);
            foreach(pipeline_list_dirs($path) as $woundSlug){
                $woundDir="$path/$woundSlug";
                $files=pipeline_list_photos($woundDir);
                if(!$files)continue;
                $date=pipeline_capture_fallback($woundSlug,$manifest,$woundDir.'/'.$files[0]);
                pipeline_import_wound_photos($libraries[$libId],$woundDir,$woundSlug,$date,$patientDir,$manifest);
            }
        }
        $ordered=[];
        $order=is_array($manifest['library_order']??null)?$manifest['library_order']:[];
        foreach($order as $libId){
            if(!is_string($libId)||empty($libraries[$libId]['wounds']))continue;
            $ordered[]=pipeline_finalize_library($libraries[$libId]);
            unset($libraries[$libId]);
        }
        foreach($libraries as $lib){if(!empty($lib['wounds']))$ordered[]=pipeline_finalize_library($lib);}
        if(!$ordered)fail('That photo pipeline did not contain any libraries.',500);
        pipeline_apply_manifest_notes($ordered,$manifest);
        atomic_write($dataFile,['patient'=>$patient,'seed_version'=>1,'revision'=>1,'libraries'=>$ordered]);
        ensure_avatar_assets($patientDir);
        return $patient['name'];
    } finally {
        flock($lock,LOCK_UN);
        fclose($lock);
    }
}
require_once __DIR__ . '/accounts.php';
function current_page_url(): string {
    $query=$_GET;
    unset($query['action']);
    return 'index.php'.($query?'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986):'');
}
function placeholders_dir(): string { return __DIR__ . '/placeholders'; }
function avatar_svg(string $serial, string $gender): string {
    $female=strtolower($gender)==='female';
    $serialXml=htmlspecialchars($serial, ENT_XML1);
    $hair=$female
      ? '<path fill="#4a5f63" d="M196 248c18-86 78-148 124-148s106 62 124 148c8 38 4 70-10 92-22 14-70 24-114 24s-92-10-114-24c-14-22-18-54-10-92z"/><circle cx="320" cy="268" r="78" fill="#8aa0a4"/><path fill="#4a5f63" d="M232 248c8 42 40 72 88 72s80-30 88-72c-16 28-48 48-88 48s-72-20-88-48z"/><path fill="#6d8589" d="M176 560c18-92 70-150 144-150s126 58 144 150v160H176z"/>'
      : '<path fill="#3f5357" d="M230 214c10-54 44-96 90-96s80 42 90 96c6 28 2 48-8 62-20 8-52 14-82 14s-62-6-82-14c-10-14-14-34-8-62z"/><circle cx="320" cy="262" r="80" fill="#8aa0a4"/><path fill="#6d8589" d="M150 560c22-100 78-156 170-156s148 56 170 156v160H150z"/>';
    $size=$female?'26':'28';
    return '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="800" viewBox="0 0 640 800"><rect width="640" height="800" fill="#07090b"/>'.$hair.'<text x="320" y="756" text-anchor="middle" fill="#fff" font-family="system-ui,sans-serif" font-size="'.$size.'" font-weight="700">'.$serialXml.'</text></svg>';
}
function publish_avatar_portraits(): void {
    $dir=placeholders_dir();
    if(!is_dir($dir)&&!mkdir($dir,0770,true)&&!is_dir($dir)) return;
    foreach(['female'=>'avatar-female.png','male'=>'avatar-male.png'] as $gender=>$file){
        $src=demo_generated_source($file);
        $dest="$dir/$gender.png";
        if($src&&(!is_file($dest)||filesize($dest)!==filesize($src)))copy($src,$dest);
        $svg="$dir/$gender.svg";
        if(!is_file($dest)&&!is_file($svg))file_put_contents($svg,avatar_svg($gender==='female'?'AVATAR-FEMALE':'AVATAR-MALE',$gender));
        if(is_file($dest)&&is_file($svg))unlink($svg);
    }
}
function is_generic_avatar(string $avatar): bool {
    return $avatar===''||(bool)preg_match('/^IMG-AVATAR-(MALE|FEMALE)\.(svg|png)$/',$avatar);
}
function is_blank_avatar(string $avatar): bool {
    return $avatar==='blank';
}
function blank_avatar_mark(): string {
    return '<svg viewBox="0 0 64 64" aria-hidden="true"><circle cx="32" cy="20" r="11" fill="currentColor"/><path fill="currentColor" d="M16 56c1.2-14 8-20 16-20s14.8 6 16 20z"/></svg>';
}
function install_patient_avatar(string $patientDir,array &$data): bool {
    publish_avatar_portraits();
    $gender=(string)($data['patient']['gender']??'Female');
    $avatar=(string)($data['patient']['avatar']??'');
    if(!is_generic_avatar($avatar))return false;
    $which=str_contains($avatar,'MALE')||($avatar===''&&strcasecmp($gender,'male')===0)?'male':'female';
    if(str_contains($avatar,'FEMALE'))$which='female';
    $name=$which==='male'?'IMG-AVATAR-MALE.png':'IMG-AVATAR-FEMALE.png';
    $src=placeholders_dir()."/$which.png";
    if(!is_file($src))return false;
    if(!is_dir($patientDir)&&!mkdir($patientDir,0770,true)&&!is_dir($patientDir))return false;
    $dest="$patientDir/$name";
    $changed=false;
    if(!is_file($dest)||filesize($dest)!==filesize($src)){
        if(!copy($src,$dest))return false;
        $changed=true;
    }
    if($avatar!==$name){$data['patient']['avatar']=$name;$changed=true;}
    foreach(['IMG-AVATAR-FEMALE.svg','IMG-AVATAR-MALE.svg'] as $old){
        if($old===$name||!is_file("$patientDir/$old"))continue;
        unlink("$patientDir/$old");
        $changed=true;
    }
    return $changed;
}
function remove_replaced_avatar(string $patientDir, string $avatar): void {
    if(is_generic_avatar($avatar))return;
    $file=basename($avatar);
    if(!preg_match('/^[A-Za-z0-9._-]+\.(svg|png|jpe?g|webp)$/',$file))return;
    $path=$patientDir.'/'.$file;
    $real=realpath($path);
    $base=realpath($patientDir);
    if(!$real||!$base||dirname($real)!==$base||!is_file($real))return;
    unlink($real);
}
function placeholder_avatars_dir(): string { return __DIR__.'/placeholder-avatars'; }
function placeholder_avatar_files(): array {
    $dir=placeholder_avatars_dir();
    if(!is_dir($dir))return [];
    $files=[];
    foreach(scandir($dir)?:[] as $file){
        if(!preg_match('/^[a-z0-9_]+\.png$/',$file)||!is_file("$dir/$file"))continue;
        $files[]=$file;
    }
    $rank=array_flip(['child_asian_female.png','child_asian_male.png','child_black_female.png','child_black_male.png','adult_female.png','adult_male.png','senior_asian_female.png','senior_asian_male.png','senior_black_female.png','senior_black_male.png']);
    usort($files,static function(string $a,string $b) use ($rank): int {
        $ra=$rank[$a]??1000;$rb=$rank[$b]??1000;
        return $ra===$rb?strcmp($a,$b):$ra<=>$rb;
    });
    return $files;
}
function placeholder_avatar_label(string $file): string {
    $bits=explode('_',pathinfo($file,PATHINFO_FILENAME));
    $age=['child'=>'Child','adult'=>'Adult','senior'=>'Older'][$bits[0]??'']??ucfirst((string)($bits[0]??'Portrait'));
    $look='';$gender='';
    foreach(array_slice($bits,1) as $bit){
        if($bit==='female')$gender=($bits[0]??'')==='child'?'girl':'woman';
        elseif($bit==='male')$gender=($bits[0]??'')==='child'?'boy':'man';
        elseif($bit!=='')$look=ucfirst($bit);
    }
    $parts=array_values(array_filter([$age,$look,$gender],static fn(string $part)=>$part!==''));
    return $parts?implode(' ',$parts):'Portrait';
}
function placeholder_avatar_picker(string $current): string {
    $o='<div class="avatar-picker">';
    $o.='<label class="avatar-pick"><input type="radio" name="avatar_choice" value="blank"'.($current==='blank'?' checked':'').'><span class="avatar-blank">'.blank_avatar_mark().'</span><span class="sr-only">Blank</span></label>';
    foreach(placeholder_avatar_files() as $file){
        $src=app_asset_url('index.php?action=avatar-placeholder&file='.rawurlencode($file));
        $o.='<label class="avatar-pick"><input type="radio" name="avatar_choice" value="'.h($file).'"'.($file===$current?' checked':'').'><img src="'.$src.'" alt="'.h(placeholder_avatar_label($file)).'"></label>';
    }
    return $o.'</div>';
}
function apply_avatar_choice(string $patientDir, array &$patient, string $choice): void {
    $previous=(string)($patient['avatar']??'');
    if($choice==='keep')return;
    if($choice==='blank'){
        $patient['avatar']='blank';
        if(!is_blank_avatar($previous))remove_replaced_avatar($patientDir,$previous);
        return;
    }
    if(in_array($choice,placeholder_avatar_files(),true)){
        $src=placeholder_avatars_dir().'/'.$choice;
        $dest=$patientDir.'/'.$choice;
        if((!is_file($dest)||filesize($dest)!==filesize($src))&&!copy($src,$dest))fail('Could not store the portrait.',500);
        $patient['avatar']=$choice;
        if($previous!==$choice)remove_replaced_avatar($patientDir,$previous);
        return;
    }
    if($choice!=='upload')fail('Choose a portrait option.');
    if(!isset($_FILES['avatar'])||!is_array($_FILES['avatar']))fail('Choose a portrait to upload.');
    $err=(int)($_FILES['avatar']['error']??UPLOAD_ERR_NO_FILE);
    if($err===UPLOAD_ERR_NO_FILE)fail('Choose a portrait to upload.');
    if($err!==UPLOAD_ERR_OK)fail('The portrait could not be uploaded.');
    if((int)($_FILES['avatar']['size']??0)>MAX_UPLOAD)fail('Portrait exceeds the 15 MB limit.',413);
    $tmp=(string)($_FILES['avatar']['tmp_name']??'');
    $info=@getimagesize($tmp);
    $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    if(!$info||!isset($types[$info['mime']]))fail('Portrait must be a valid JPEG, PNG, or WebP image.');
    $name='avatar-'.bin2hex(random_bytes(4)).'.'.$types[$info['mime']];
    if(!move_uploaded_file($tmp,$patientDir.'/'.$name))fail('Could not store the portrait.',500);
    $patient['avatar']=$name;
    if($previous!==$name)remove_replaced_avatar($patientDir,$previous);
}
function text_length(string $value): int {
    return function_exists('mb_strlen')?mb_strlen($value,'UTF-8'):strlen($value);
}
function save_patient_details(): void {
    global $patientDir;
    $d=load_data();
    if(isset($_POST['expected_revision'])&&(int)$_POST['expected_revision']!==(int)$d['revision'])fail('Conflict: the server record changed. Reload the server version or review and retry the pending change.',409);
    $p=&$d['patient'];
    $name=trim(preg_replace('/\s+/u',' ',(string)($_POST['name']??''))??'');
    if($name===''||text_length($name)>80)fail('Enter a patient name of 80 characters or fewer.');
    $account=trim((string)($_POST['account_number']??''));
    if(text_length($account)>40)fail('Account number must be 40 characters or fewer.');
    $ageRaw=trim((string)($_POST['age']??''));
    if(!preg_match('/^\d{1,3}$/',$ageRaw)||(int)$ageRaw>130)fail('Enter an age from 0 to 130.');
    $height=trim((string)($_POST['height']??''));
    if(text_length($height)>40)fail('Height must be 40 characters or fewer.');
    $gender=trim((string)($_POST['gender']??''));
    $allowed=['Female','Male'];
    $previousGender=(string)($p['gender']??'');
    if($previousGender!==''&&!in_array($previousGender,$allowed,true))$allowed[]=$previousGender;
    if(!in_array($gender,$allowed,true))fail('Choose a gender.');
    $diagnosis=trim((string)($_POST['diagnosis']??''));
    if(text_length($diagnosis)>400)fail('Diagnosis must be 400 characters or fewer.');
    $rawWeight=trim((string)($_POST['weight']??''));
    if(!preg_match('/^\d{1,4}(\.\d{1,2})?$/',$rawWeight))fail('Enter a body weight.');
    $weight=(float)$rawWeight;
    $unit=((string)($_POST['weight_unit']??'kg'))==='lb'?'lb':'kg';
    if($unit==='lb')$weight=round($weight/2.2046226218,1);
    if($weight<0.5||$weight>500)fail('Enter a body weight between 0.5 kg and 500 kg.');
    $choice=(string)($_POST['avatar_choice']??'keep');
    if($choice!=='keep'&&$choice!=='upload'&&$choice!=='blank'&&!in_array($choice,placeholder_avatar_files(),true))fail('Choose a portrait option.');
    apply_avatar_choice($patientDir,$p,$choice);
    $p['name']=$name;
    $p['account_number']=$account;
    $p['age']=(int)$ageRaw;
    $p['height']=$height;
    $p['gender']=$gender;
    $p['diagnosis']=$diagnosis;
    $p['weight_kg']=$weight;
    save_data($d);
    $_SESSION['flash']='Patient details saved.';
    $return=(string)($_POST['return_to']??'');
    if(!preg_match('/^index\.php(?:\?[^\r\n]*)?$/',$return))$return='index.php?patient='.rawurlencode(active_patient_id());
    header('Location: '.$return,true,303);exit;
}
function ensure_avatar_assets(string $patientDir): void {
    publish_avatar_portraits();
    $dataFile=$patientDir.'/record.json';
    if(!is_file($dataFile))return;
    $data=json_decode((string)file_get_contents($dataFile),true);
    if(!is_array($data)||!install_patient_avatar($patientDir,$data))return;
    $data['revision']=($data['revision']??0)+1;
    atomic_write($dataFile,$data);
}
function ensure_all_avatar_assets(string $root): void {
    $dir=$root.'/patients';
    if(!is_dir($dir)){publish_avatar_portraits();return;}
    foreach(scandir($dir)?:[] as $id){
        if($id==='.'||$id==='..'||!safe_id($id))continue;
        ensure_avatar_assets($dir.'/'.$id);
    }
}
function patient_profile(array $d): array {
    $p=is_array($d['patient']??null)?$d['patient']:[];
    $gender=(string)($p['gender']??'Female');
    $avatar=(string)($p['avatar']??generic_avatar_name($gender));
    return [
        'id'=>(string)($p['id']??DEFAULT_PATIENT_ID),
        'name'=>(string)($p['name']??'Sample Patient'),
        'account_number'=>(string)($p['account_number']??'A-10042'),
        'age'=>(int)($p['age']??64),
        'height'=>trim((string)($p['height']??'')),
        'weight_kg'=>(float)($p['weight_kg']??78.2),
        'gender'=>$gender,
        'diagnosis'=>(string)($p['diagnosis']??'Postoperative left heel wound with posterior heel donor site'),
        'avatar'=>$avatar,
    ];
}
function wound_notes_for(array $w,string $date): array {
    $notes=$w['day_notes'][$date]??[];
    return is_array($notes)?array_values($notes):[];
}
function update_note_id(string $woundId,string $date): string { return 'update-note-'.$woundId.'-'.$date; }
function update_note_for(array $w,string $date): string {
    $id=update_note_id((string)($w['id']??''),$date);
    foreach(wound_notes_for($w,$date) as $note)if(($note['id']??'')===$id)return trim((string)($note['text']??''));
    return '';
}
function migrate_legacy_wound_notes(array &$d): bool {
    $changed=false;
    foreach($d['libraries'] as &$lib){
        foreach($lib['wounds'] as &$w){
            if(!isset($w['day_notes'])||!is_array($w['day_notes'])){$w['day_notes']=[];$changed=true;}
            $legacy=$w['notes']??[];
            if(!is_array($legacy)||!$legacy){
                if(!is_array($w['notes']??null)){$w['notes']=[];$changed=true;}
                continue;
            }
            $dates=array_keys($w['updates']??[]);
            sort($dates);
            $target=(string)($dates[0]??($lib['start_date']??''));
            if($target==='')continue;
            $w['day_notes'][$target]=array_values(array_merge($w['day_notes'][$target]??[],$legacy));
            $w['notes']=[];
            $changed=true;
        }
        unset($w);
    }
    unset($lib);
    return $changed;
}
function migrate_update_notes(array &$d): bool {
    $changed=false;
    foreach($d['libraries'] as &$lib){
        foreach($lib['wounds'] as &$w){
            if(!isset($w['day_notes'])||!is_array($w['day_notes'])){$w['day_notes']=[];$changed=true;}
            if(!is_array($w['updates']??null))continue;
            foreach($w['updates'] as $date=>&$update){
                if(!is_array($update)||!array_key_exists('note',$update))continue;
                $text=trim((string)$update['note']);
                if($text!==''){
                    $isDayNote=false;
                    foreach(($lib['day_notes'][$date]??[]) as $dayNote)if(trim((string)($dayNote['text']??''))===$text){$isDayNote=true;break;}
                    $w['day_notes'][$date]??=[];$id=update_note_id((string)($w['id']??''),(string)$date);$found=false;
                    foreach($w['day_notes'][$date] as $note)if(($note['id']??'')===$id||trim((string)($note['text']??''))===$text){$found=true;break;}
                    if(!$isDayNote&&!$found){
                        $created=now();
                        foreach(($update['photos']??[]) as $photo)if(!empty($photo['created_at'])){$created=(string)$photo['created_at'];break;}
                        $w['day_notes'][$date][]=['id'=>$id,'text'=>$text,'created_at'=>$created];
                    }
                }
                unset($update['note']);$changed=true;
            }
            unset($update);
        }
        unset($w);
    }
    unset($lib);
    return $changed;
}
function remove_duplicate_day_notes(array &$d): bool {
    $changed=false;
    foreach($d['libraries'] as &$lib){
        foreach($lib['wounds'] as &$w){
            foreach(($w['day_notes']??[]) as $date=>$notes){
                $dayTexts=[];
                foreach(($lib['day_notes'][$date]??[]) as $note)$dayTexts[]=trim((string)($note['text']??''));
                if(!$dayTexts||!is_array($notes))continue;
                $filtered=array_values(array_filter($notes,static fn($note)=>!in_array(trim((string)($note['text']??'')),$dayTexts,true)));
                if(count($filtered)===count($notes))continue;
                $w['day_notes'][$date]=$filtered;$changed=true;
            }
        }
        unset($w);
    }
    unset($lib);
    return $changed;
}
function load_data(): array { global $dataFile; $raw=@file_get_contents($dataFile); $d=$raw===false?null:json_decode($raw,true); if (!is_array($d)) fail('The patient record is unavailable or invalid.',500); $d['patient']=patient_profile($d); $changed=migrate_legacy_wound_notes($d); if(migrate_update_notes($d))$changed=true; if(remove_duplicate_day_notes($d))$changed=true; if($changed)save_data($d); return $d; }
function save_data(array $d): void { global $dataFile; $d['revision']=($d['revision']??0)+1; atomic_write($dataFile,$d); }
function &library(array &$d,string $id): array { foreach($d['libraries'] as &$x) if($x['id']===$id)return $x; fail('Library not found.',404); }
function &wound(array &$lib,string $id): array { foreach($lib['wounds'] as &$x) if($x['id']===$id)return $x; fail('Wound not found.',404); }
function remove_tree(string $path,string $scope): void { $realBase=realpath($scope); $real=realpath($path); if(!$real||!$realBase||!str_starts_with($real.DIRECTORY_SEPARATOR,$realBase.DIRECTORY_SEPARATOR)) return; if(is_link($real)) fail('Refusing to delete linked storage.',400); $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($real,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST); foreach($it as $f){if($f->isLink())fail('Refusing to delete linked storage.',400); $f->isDir()?rmdir($f->getPathname()):unlink($f->getPathname());} rmdir($real); }

const SESSION_IDLE_SECONDS=43200;
$sessionDir=$root.'/sessions';
if((is_dir($sessionDir)||@mkdir($sessionDir,0700,true))&&is_writable($sessionDir))session_save_path($sessionDir);
ini_set('session.gc_maxlifetime',(string)SESSION_IDLE_SECONDS);
session_name('skin_wound_viewer'); session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Strict','use_strict_mode'=>true,'cookie_lifetime'=>SESSION_IDLE_SECONDS,'gc_maxlifetime'=>SESSION_IDLE_SECONDS]);
if(($_SESSION['auth']??false)===true&&!isset($_GET['action'])&&session_status()===PHP_SESSION_ACTIVE)setcookie(session_name(),session_id(),['expires'=>time()+SESSION_IDLE_SECONDS,'path'=>session_get_cookie_params()['path'],'httponly'=>true,'samesite'=>'Strict']);
$action=$_GET['action']??'';
/* APP_VERSION hashes the contents of every shell file so any edit (not just mtime/size of index.php) is a new release. CSS, JS, the service worker and the offline-plan list all live in index.php. */
function app_shell_files(): array { return [__FILE__]; }
function app_version(): string {
    static $v=null; if($v!==null)return $v;
    $h=hash_init('sha1');
    foreach(app_shell_files() as $f){ hash_update($h,$f."\0"); hash_update($h,is_file($f)?(string)file_get_contents($f):'-'); }
    return $v=substr(hash_final($h),0,10);
}
function app_asset_url(string $url): string {
    if(preg_match('/(?:\?|&)v=/',$url))return $url;
    return $url.(strpos($url,'?')===false?'?':'&').'v='.APP_VERSION;
}
define('APP_VERSION',app_version());
if($action==='version'){header('Content-Type: application/json');header('Cache-Control: no-store, no-cache, must-revalidate');echo json_encode(['version'=>APP_VERSION]);exit;}
if($action==='manifest'){$host=(string)($_SERVER['HTTP_HOST']??'localhost');if(!preg_match('/^[A-Za-z0-9.-]+(?::\d+)?$/',$host))$host='localhost';$scheme=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http';$appUrl=$scheme.'://'.$host.(string)($_SERVER['SCRIPT_NAME']??'/index.php');header('Content-Type: application/manifest+json');header('Cache-Control: no-cache, must-revalidate');echo json_encode(['id'=>'./index.php','version'=>APP_VERSION,'name'=>APP_NAME,'short_name'=>'Wound Viewer','description'=>'A private wound-progress record viewer with user-controlled offline copies.','lang'=>'en','start_url'=>'./index.php','scope'=>'./','display'=>'standalone','display_override'=>['standalone','browser'],'launch_handler'=>['client_mode'=>'focus-existing'],'orientation'=>'any','background_color'=>'#f4f7f6','theme_color'=>'#164e63','categories'=>['medical','productivity'],'related_applications'=>[['platform'=>'webapp','url'=>app_asset_url($appUrl.'?action=manifest'),'id'=>$appUrl]],'icons'=>[['src'=>app_asset_url('index.php?action=icon&size=192&format=png'),'sizes'=>'192x192','type'=>'image/png','purpose'=>'any maskable'],['src'=>app_asset_url('index.php?action=icon&size=512&format=png'),'sizes'=>'512x512','type'=>'image/png','purpose'=>'any maskable'],['src'=>app_asset_url('index.php?action=icon&size=512'),'sizes'=>'any','type'=>'image/svg+xml','purpose'=>'any']]]);exit;}
if($action==='icon'){$s=($_GET['size']??'192')==='512'?512:192;if(($_GET['format']??'')==='png'&&function_exists('imagecreatetruecolor')){header('Content-Type: image/png');$image=imagecreatetruecolor($s,$s);$blue=imagecolorallocate($image,22,78,99);$white=imagecolorallocate($image,255,255,255);imagefilledrectangle($image,0,0,$s,$s,$blue);$stroke=max(10,(int)round($s*.1));$start=(int)round($s*.28);$end=(int)round($s*.72);$middle=(int)round($s*.5);imagefilledrectangle($image,$start,$middle-(int)($stroke/2),$end,$middle+(int)($stroke/2),$white);imagefilledrectangle($image,$middle-(int)($stroke/2),$start,$middle+(int)($stroke/2),$end,$white);imagepng($image);imagedestroy($image);exit;}header('Content-Type: image/svg+xml');echo '<svg xmlns="http://www.w3.org/2000/svg" width="'.$s.'" height="'.$s.'"><rect width="100%" height="100%" rx="36" fill="#164e63"/><path d="M'.($s*.28).' '.($s*.5).'h'.($s*.44).'M'.($s*.5).' '.($s*.28).'v'.($s*.44).'" stroke="white" stroke-width="'.($s*.1).'" stroke-linecap="round"/></svg>';exit;}
if($action==='service-worker'){header('Content-Type: application/javascript');header('Cache-Control: no-cache, no-store, must-revalidate');header('Service-Worker-Allowed: ./');echo "const APP_VERSION='".APP_VERSION."';\n";echo <<<'JS'
const SHELL='swcv-shell-'+APP_VERSION,PATIENT_CACHE='swcv-patient-';
const CACHE_META='./__swcv-cache-meta';
const OFFLINE_SHELL='swcv-offline-shell',OFFLINE_STATE='swcv-offline-state',OFFLINE_FLAG='./__swcv-offline-mode';
let offlineOn=null,offlineIndex=null;
self.addEventListener('install',event=>event.waitUntil(caches.open(SHELL).then(c=>c.put(CACHE_META,new Response(JSON.stringify({version:APP_VERSION,cachedAt:new Date().toISOString()}),{headers:{'Content-Type':'application/json'}}))).catch(()=>{}).then(()=>self.skipWaiting())));
self.addEventListener('activate',event=>event.waitUntil((async()=>{
  const keys=await caches.keys();
  await Promise.all(keys.map(key=>{
    if(key===SHELL||key===OFFLINE_STATE)return null;
    if(key.startsWith('swcv-'))return caches.delete(key);
    return null;
  }));
  await self.clients.claim();
  const clients=await self.clients.matchAll({type:'window',includeUncontrolled:true});
  for(const c of clients)c.postMessage({type:'swcv-caches-cleared',version:APP_VERSION});
})()));
self.addEventListener('message',event=>{
  const m=event.data||{};
  if(m.type==='swcv-offline-mode'){offlineOn=!!m.on;offlineIndex=null}
  else if(m.type==='swcv-offline-reindex')offlineIndex=null;
});
async function readOfflineMode(){if(offlineOn!==null)return offlineOn;try{const hit=await (await caches.open(OFFLINE_STATE)).match(OFFLINE_FLAG);offlineOn=hit?!!(await hit.json()).on:false}catch(e){offlineOn=false}return offlineOn}
function isRealResponse(response,request){
  if(!response||!response.ok)return false;
  if(response.type==='opaque'||response.type==='opaqueredirect'||response.type==='error')return false;
  if(response.redirected){
    try{const want=new URL(request.url,self.registration.scope),got=new URL(response.url);if(want.origin!==got.origin||want.pathname!==got.pathname)return false}catch(e){return false}
  }
  const mark=response.headers.get('X-SWCV-Offline')||'';
  if(mark==='miss'||mark==='placeholder'||mark==='fallback')return false;
  return true;
}
async function putReal(cache,request,response){if(!isRealResponse(response,request))return false;await cache.put(request,response);return true;}
function normKey(input){const u=new URL(input,self.registration.scope);let path=u.pathname;if(path.endsWith('/'))path+='index.php';const q=[...u.searchParams].filter(([k])=>k!=='v'&&k!=='t').sort((a,b)=>a[0]===b[0]?(a[1]<b[1]?-1:a[1]>b[1]?1:0):(a[0]<b[0]?-1:1));return path+'?'+new URLSearchParams(q).toString()}
async function buildOfflineIndex(){const map=new Map(),pages=[];for(const name of await caches.keys()){if(name!==OFFLINE_SHELL&&!name.startsWith(PATIENT_CACHE))continue;const cache=await caches.open(name);for(const req of await cache.keys()){const key=normKey(req.url);if(!map.has(key))map.set(key,{name,url:req.url});const u=new URL(req.url);if(!u.searchParams.has('action'))pages.push({name,url:req.url,p:u.searchParams})}}return{map,pages}}
function offlineCacheIndex(){if(!offlineIndex)offlineIndex=buildOfflineIndex().catch(e=>{offlineIndex=null;throw e});return offlineIndex}
async function fromEntry(entry){if(!entry)return null;return (await caches.open(entry.name)).match(entry.url)}
function dayNumber(d){const t=Date.parse(d+'T00:00:00Z');return isNaN(t)?null:t/864e5}
function pickCachedPage(pages,want){
  const pid=want.get('patient');if(!pid)return null;
  const lib=want.get('library')||'',date=want.get('date')||'',view=want.get('view')==='gallery'?'gallery':'day',wantDay=date?dayNumber(date):null;
  let best=null,bestScore=-Infinity;
  for(const c of pages){
    if(c.p.get('patient')!==pid)continue;
    const cl=c.p.get('library')||'',cd=c.p.get('date')||'',cv=c.p.get('view')==='gallery'?'gallery':'day';
    let score=0;
    if(lib){if(cl===lib)score+=1000;else if(cl)score-=500}else if(!cl)score+=1000;
    if(cv===view)score+=200;
    if(wantDay!==null&&cd){const diff=dayNumber(cd)-wantDay;score+=100-Math.min(99,Math.abs(diff))-(diff>0?0.5:0)}
    else if(wantDay===null){score+=cd?(dayNumber(cd)||0)/1e6:150}
    if(score>bestScore){bestScore=score;best=c}
  }
  return best;
}
function offlineMissPage(){return new Response('<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Not saved for offline use</title><style>body{font:16px/1.5 system-ui,sans-serif;background:#f4f7f6;color:#163238;margin:0;display:grid;place-items:center;min-height:100vh}main{max-width:460px;margin:24px;padding:28px;background:#fff;border:1px solid #d7e3e0;border-radius:14px}a{color:#0f5c69;font-weight:700}</style></head><body><main><h1>Not saved for offline use</h1><p>Offline mode is on, and this page was not saved to this device.</p><p><a href="./index.php">Back to patients</a></p><p>To load it, turn Offline mode off while you have internet, or update the offline copy.</p></main></body></html>',{status:503,headers:{'Content-Type':'text/html; charset=utf-8','X-SWCV-Offline':'miss'}})}
async function cacheOnly(request){
  const url=new URL(request.url);
  const exact=await caches.match(request);if(exact)return exact;
  const {map,pages}=await offlineCacheIndex();
  const hit=await fromEntry(map.get(normKey(url)));if(hit)return hit;
  if(!url.searchParams.has('action')){
    const page=await fromEntry(pickCachedPage(pages,url.searchParams));if(page)return page;
    if(!url.searchParams.get('patient')){const front=await fromEntry(map.get(normKey(new URL('index.php',self.registration.scope))));if(front)return front}
    return offlineMissPage();
  }
  return new Response('',{status:504,statusText:'Not saved for offline use',headers:{'X-SWCV-Offline':'miss'}});
}
async function offlineResponse(request,url){
  if(url.searchParams.get('action')==='version')return fetch(request).catch(()=>new Response(JSON.stringify({version:null,offline:true}),{status:503,headers:{'Content-Type':'application/json'}}));
  return cacheOnly(request);
}
async function offlinePage(request){
  const exact=await caches.match(request);if(exact)return exact;
  try{const {pages}=await offlineCacheIndex();const page=await fromEntry(pickCachedPage(pages,new URL(request.url).searchParams));if(page)return page}catch(e){}
  for(const key of await caches.keys()){
    if(!key.startsWith(PATIENT_CACHE)&&key!==OFFLINE_SHELL)continue;
    const cache=await caches.open(key);
    const page=(await cache.keys()).find(entry=>{const url=new URL(entry.url);return !url.searchParams.has('action')});
    if(page){const response=await cache.match(page);if(response)return response;}
  }
  return new Response('<!doctype html><title>Offline</title><main><h1>Offline</h1><p>No synced record is available on this device.</p></main>',{status:503,headers:{'Content-Type':'text/html; charset=utf-8','X-SWCV-Offline':'placeholder'}});
}
function normalResponse(request,url){
  if(url.searchParams.get('action')==='media')return caches.match(request).then(hit=>hit||fetch(request));
  if(request.mode==='navigate')return fetch(request).catch(()=>offlinePage(request));
  return fetch(request);
}
self.addEventListener('fetch',event=>{
  const request=event.request,url=new URL(request.url);if(url.origin!==location.origin||request.method!=='GET')return;
  if(request.headers.get('X-SWCV-Fill')==='1')return;
  if(url.searchParams.get('action')==='service-worker')return;
  if(offlineOn===false){if(url.searchParams.get('action')==='media'||request.mode==='navigate')event.respondWith(normalResponse(request,url));return}
  event.respondWith(readOfflineMode().then(on=>on?offlineResponse(request,url):normalResponse(request,url)));
});
JS;exit;}

$samplePatientDir=$root.'/patients/'.DEFAULT_PATIENT_ID;$sampleDataFile=$samplePatientDir.'/record.json';
if(!is_file($sampleDataFile)||!is_file($accountFile)){
    $_SESSION['setup_csrf']??=bin2hex(random_bytes(24));
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&($_POST['op']??'')==='create_sample_pack'){
        if(!hash_equals((string)$_SESSION['setup_csrf'],(string)($_POST['setup_csrf']??'')))fail('Invalid setup request.',403);
        seed($sampleDataFile,$samplePatientDir);
        ensure_demo_photo_dates($sampleDataFile,$samplePatientDir);
        seed_account($accountFile);
        ensure_accounts($accountFile);
        ensure_avatar_assets($samplePatientDir);
        header('Location: index.php');exit;
    }
    first_run_page((string)$_SESSION['setup_csrf']);
}
ensure_demo_photo_dates($sampleDataFile,$samplePatientDir);
if(!is_file($dataFile))fail('Patient record not found.',404);
ensure_all_avatar_assets($root);
ensure_accounts($accountFile);

$accounts=load_accounts();
$authed=($_SESSION['auth']??false)===true;
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['op']??'')==='login'){
    $username=trim((string)($_POST['username']??''));$password=(string)($_POST['password']??'');$matched=null;
    foreach($accounts as $candidate)if(strcasecmp($candidate['username'],$username)===0&&password_verify($password,$candidate['password_hash'])){$matched=$candidate;break;}
    if($matched){session_regenerate_id(true);$_SESSION=['auth'=>true,'username'=>$matched['username'],'csrf'=>bin2hex(random_bytes(24))];$back=(string)($_POST['return_to']??'');if(!preg_match('/^index\.php(\?[^#\s]*)?$/',$back)||str_contains($back,'action='))$back='index.php';header('Location: '.$back,true,303);exit;}
    $_SESSION['login_error']='Incorrect username or password.';header('Location: index.php',true,303);exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['op']??'')==='logout'){
    $_SESSION=[];
    if(ini_get('session.use_cookies')){
        $params=session_get_cookie_params();
        setcookie(session_name(),'',['expires'=>time()-42000,'path'=>$params['path'],'domain'=>$params['domain'],'secure'=>$params['secure'],'httponly'=>$params['httponly'],'samesite'=>$params['samesite']??'Strict']);
    }
    session_destroy();
    header('Clear-Site-Data: "cache", "storage"');
    header('Location: index.php',true,303);
    exit;
}
$account=null;
if($authed){
    foreach($accounts as $candidate)if(hash_equals($candidate['username'],(string)($_SESSION['username']??''))){$account=$candidate;break;}
    if(!$account){$_SESSION=[];session_destroy();header('Location: index.php',true,303);exit;}
    if((isset($_GET['patient'])||isset($_POST['patient']))&&!account_can_access($account,$patientId))fail('Patient record not found.',404);
}
if($_SERVER['REQUEST_METHOD']==='POST'){
    $op=$_POST['op']??'';
    if(!$authed) fail('Authentication required.',401);
    if(!hash_equals((string)($_SESSION['csrf']??''),(string)($_POST['csrf']??'')))fail('Invalid CSRF token.',403);
    if(!is_array($account)||!account_can($account,(string)$op))fail('You do not have permission to do that.',403);
    if($op==='account_save'){
        $display=trim((string)($_POST['display_name']??''));
        if($display===''||strlen($display)>80)fail('Enter a name of 80 characters or fewer.');
        $current=(string)($_POST['current_password']??'');$new=(string)($_POST['new_password']??'');$confirm=(string)($_POST['confirm_password']??'');
        $changingPassword=$current!==''||$new!==''||$confirm!=='';
        if($changingPassword){
            if($current===''||$new===''||$confirm==='')fail('Complete every password field to change your password.');
            if(!password_verify($current,$account['password_hash']))fail('Your current password is incorrect.');
            if(strlen($new)<8)fail('Your new password must contain at least 8 characters.');
            if(!hash_equals($new,$confirm))fail('Your new password and confirmation do not match.');
            $account['password_hash']=password_hash($new,PASSWORD_DEFAULT);
        }
        $account['display_name']=$display;
        save_account($account);
        $_SESSION['flash']='Account information saved.';
        $return=(string)($_POST['return_to']??'index.php');
        if(!preg_match('/^index\.php(?:\?[^\r\n]*)?$/',$return))$return='index.php';
        header('Location: '.$return);exit;
    }
    if($op==='patient_import'){
        $pipelineId=(string)($_POST['pipeline_id']??'');
        if(!safe_id($pipelineId))fail('Patient record not found.',404);
        $imported=import_pipeline_patient($root,$pipelineId);
        if(!account_can_access($account,$pipelineId)){$account['patient_ids'][]=$pipelineId;$account['patient_scope']=true;save_account($account);}
        $_SESSION['flash']=$imported.' record imported.';
        header('Location: index.php');exit;
    }
    if($op==='patient_save')save_patient_details();
    $d=load_data(); if(isset($_POST['expected_revision'])&&(int)$_POST['expected_revision']!==(int)$d['revision'])fail('Conflict: the server record changed. Reload the server version or review and retry the pending change.',409); $libId=(string)($_POST['library_id']??''); if($libId!==''&&!safe_id($libId))fail('Invalid library ID.');
    $redirect='index.php?patient='.active_patient_id();
    try {
      if($op==='library_save'){$name=trim((string)($_POST['name']??''));$type=(string)($_POST['type']??'');$date=(string)($_POST['start_date']??'');$allowed=['Pressure Injury','Mole Monitoring','Postoperative Wound','Custom'];if($name===''||!in_array($type,$allowed,true)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||$date>gmdate('Y-m-d')||($type==='Custom'&&trim((string)($_POST['custom_type']??''))===''))fail('Name, valid type, and a non-future starting date are required.');if($libId===''){$libId=new_id('library');$created=['id'=>$libId,'name'=>$name,'type'=>$type,'custom_type'=>trim((string)($_POST['custom_type']??'')),'start_date'=>$date,'description'=>trim((string)($_POST['description']??'')),'revision'=>1,'notes'=>[],'day_notes'=>[],'wounds'=>[]];if($type==='Postoperative Wound')$created['count_rows']=default_count_rows($created);$d['libraries'][]=$created;}else{$l=&library($d,$libId);foreach(['name'=>$name,'type'=>$type,'custom_type'=>trim((string)($_POST['custom_type']??'')),'start_date'=>$date,'description'=>trim((string)($_POST['description']??''))] as $k=>$v)$l[$k]=$v;$l['revision']++;} $redirect.='&library='.$libId;}
      elseif($op==='library_delete'){$idx=null;foreach($d['libraries'] as $i=>$l)if($l['id']===$libId)$idx=$i;if($idx===null)fail('Library not found.',404);remove_tree("$patientDir/libraries/$libId","$patientDir/libraries");array_splice($d['libraries'],$idx,1);}
      elseif($op==='wound_save'){$l=&library($d,$libId);$wid=(string)($_POST['wound_id']??'');$name=trim((string)($_POST['name']??''));if($name==='')fail('Wound name is required.');$payload=['name'=>$name,'location'=>trim((string)($_POST['location']??'')),'active'=>isset($_POST['active'])];if($wid===''){$wid=new_id('wound');$l['wounds'][]=['id'=>$wid]+$payload+['notes'=>[],'day_notes'=>[],'updates'=>[]];}else{$w=&wound($l,$wid);foreach($payload as $k=>$v)$w[$k]=$v;}$l['revision']++;$redirect.='&library='.$libId;}
      elseif($op==='wound_delete'){$l=&library($d,$libId);$wid=(string)$_POST['wound_id'];$idx=null;foreach($l['wounds'] as $i=>$w)if($w['id']===$wid)$idx=$i;if($idx===null)fail('Wound not found.',404);remove_tree("$patientDir/libraries/$libId/wounds/$wid","$patientDir/libraries/$libId/wounds");array_splice($l['wounds'],$idx,1);$l['revision']++;$redirect.='&library='.$libId;}
      elseif($op==='update_save'){$l=&library($d,$libId);$w=&wound($l,(string)$_POST['wound_id']);$date=(string)$_POST['date'];if($date<$l['start_date']||$date>gmdate('Y-m-d'))fail('Date is outside this library timeline.');$old=$w['updates'][$date]??[];$payload=['photos'=>$old['photos']??[]];$assess=assessment_from_post();if(assessment_filled($assess))$payload['assessment']=$assess;$w['updates'][$date]=$payload;$text=trim((string)($_POST['note']??''));if(!isset($w['day_notes'])||!is_array($w['day_notes']))$w['day_notes']=[];$w['day_notes'][$date]??=[];$id=update_note_id($w['id'],$date);$found=null;foreach($w['day_notes'][$date] as $i=>$note)if(($note['id']??'')===$id)$found=$i;if($text===''){if($found!==null)array_splice($w['day_notes'][$date],$found,1);}elseif($found===null)$w['day_notes'][$date][]=['id'=>$id,'text'=>$text,'created_at'=>now()];else{$w['day_notes'][$date][$found]['text']=$text;$w['day_notes'][$date][$found]['updated_at']=now();}$l['revision']++;$redirect.='&library='.$libId.'&date='.$date;}
      elseif($op==='update_delete'){$l=&library($d,$libId);$w=&wound($l,(string)$_POST['wound_id']);$date=(string)$_POST['date'];unset($w['updates'][$date]);remove_tree("$patientDir/libraries/$libId/wounds/{$w['id']}/$date","$patientDir/libraries/$libId/wounds/{$w['id']}");$l['revision']++;$redirect.='&library='.$libId.'&date='.$date;}
      elseif(in_array($op,['note_add','note_edit','note_delete'],true)){$l=&library($d,$libId);$scope=(string)$_POST['scope'];if($scope==='library')$notes=&$l['notes'];elseif($scope==='day'){$date=(string)$_POST['date'];if($date<$l['start_date']||$date>gmdate('Y-m-d'))fail('Invalid note date.');$l['day_notes'][$date]??=[];$notes=&$l['day_notes'][$date];}elseif($scope==='wound'){$w=&wound($l,(string)$_POST['wound_id']);$date=(string)$_POST['date'];if($date<$l['start_date']||$date>gmdate('Y-m-d'))fail('Invalid note date.');$w['day_notes'][$date]??=[];$notes=&$w['day_notes'][$date];}else fail('Invalid note scope.');$nid=(string)($_POST['note_id']??'');if($op==='note_add'){$text=trim((string)$_POST['text']);if($text==='')fail('Note cannot be empty.');$notes[]=['id'=>new_id('note'),'text'=>$text,'created_at'=>now()];}else{$found=null;foreach($notes as $i=>$n)if($n['id']===$nid)$found=$i;if($found===null)fail('Note not found.',404);if($op==='note_delete')array_splice($notes,$found,1);else{$text=trim((string)$_POST['text']);if($text==='')fail('Note cannot be empty.');$notes[$found]['text']=$text;$notes[$found]['updated_at']=now();}}$l['revision']++;$redirect.='&library='.$libId.(isset($date)?'&date='.$date:'');}
      elseif(in_array($op,['placeholder','upload'],true)){$l=&library($d,$libId);$w=&wound($l,(string)$_POST['wound_id']);$date=(string)$_POST['date'];if(!isset($w['updates'][$date])){if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||$date<$l['start_date']||$date>gmdate('Y-m-d'))fail('Date is outside this library timeline.');$w['updates'][$date]=['photos'=>[]];}$id=new_id('photo');$order=count($w['updates'][$date]['photos'])+1;$angle=trim((string)($_POST['angle']??''));$ext='svg';$mime='image/svg+xml';$content='';if($op==='placeholder'){$serial='IMG-'.strtoupper(bin2hex(random_bytes(3)));$content=placeholder($serial);}else{$err=(int)($_FILES['photo']['error']??UPLOAD_ERR_NO_FILE);if($err===UPLOAD_ERR_INI_SIZE||$err===UPLOAD_ERR_FORM_SIZE)fail('Image exceeds the server upload limit.',413);if($err!==UPLOAD_ERR_OK)fail('Choose an image to upload.');if($_FILES['photo']['size']>MAX_UPLOAD)fail('Image exceeds the 15 MB limit.',413);$info=@getimagesize($_FILES['photo']['tmp_name']);$types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];if(!$info||!isset($types[$info['mime']]))fail('Upload must be a valid JPEG, PNG, or WebP image.');$mime=$info['mime'];$ext=$types[$mime];}$slug=preg_replace('/[^a-z0-9]+/','-',strtolower($angle));$name=sprintf('%02d-%s-%s.%s',$order,trim($slug,'-')?:'shot',$id,$ext);$dir="$patientDir/libraries/$libId/wounds/{$w['id']}/$date";if(!is_dir($dir)&&!mkdir($dir,0770,true))fail('Could not create photo storage.',500);$path="$dir/$name";$ok=$op==='placeholder'?file_put_contents($path,$content)!==false:move_uploaded_file($_FILES['photo']['tmp_name'],$path);if(!$ok)fail('Could not store the image.',500);$w['updates'][$date]['photos'][]=['id'=>$id,'angle'=>$angle,'caption'=>trim((string)($_POST['caption']??'')),'created_at'=>now(),'sort_order'=>$order,'filename'=>$name,'mime'=>$mime,'bytes'=>filesize($path)];$l['revision']++;$redirect.='&library='.$libId.'&date='.$date;}
      elseif(in_array($op,['photo_edit','photo_delete','photo_move'],true)){$l=&library($d,$libId);$w=&wound($l,(string)$_POST['wound_id']);$date=(string)$_POST['date'];$photos=&$w['updates'][$date]['photos'];$pi=null;foreach($photos as $i=>$p)if($p['id']===(string)$_POST['photo_id'])$pi=$i;if($pi===null)fail('Photo not found.',404);$dir="$patientDir/libraries/$libId/wounds/{$w['id']}/$date";if($op==='photo_delete'){if(is_file("$dir/{$photos[$pi]['filename']}"))unlink("$dir/{$photos[$pi]['filename']}");array_splice($photos,$pi,1);}elseif($op==='photo_edit'){$photos[$pi]['angle']=trim((string)$_POST['angle']);$photos[$pi]['caption']=trim((string)($_POST['caption']??''));}else{$to=$pi+((string)$_POST['direction']==='left'?-1:1);if(isset($photos[$to]))[$photos[$pi],$photos[$to]]=[$photos[$to],$photos[$pi]];}foreach($photos as $i=>&$p){$ext=pathinfo($p['filename'],PATHINFO_EXTENSION);$slug=trim(preg_replace('/[^a-z0-9]+/','-',strtolower($p['angle'])),'-')?:'shot';$new=sprintf('%02d-%s-%s.%s',$i+1,$slug,$p['id'],$ext);if($new!==$p['filename']&&is_file("$dir/{$p['filename']}")){rename("$dir/{$p['filename']}","$dir/.tmp-{$p['id']}.$ext");$p['_new']=$new;}$p['sort_order']=$i+1;}unset($p);foreach($photos as &$p)if(isset($p['_new'])){$tmp="$dir/.tmp-{$p['id']}.".pathinfo($p['filename'],PATHINFO_EXTENSION);rename($tmp,"$dir/{$p['_new']}");$p['filename']=$p['_new'];unset($p['_new']);}unset($p);$l['revision']++;$redirect.='&library='.$libId.'&date='.$date;}
      elseif($op==='count_row_save'||$op==='count_row_delete'){
        $l=&library($d,$libId);
        if(($l['type']??'')!=='Postoperative Wound')fail('Day count rows are only for a postoperative wound library.');
        if(!isset($l['count_rows'])||!is_array($l['count_rows']))$l['count_rows']=library_count_rows($l);
        $rid=(string)($_POST['row_id']??'');
        $back=(string)($_POST['date']??'');
        if($op==='count_row_delete'){
          $found=null;foreach($l['count_rows'] as $i=>$row)if(($row['id']??'')===$rid)$found=$i;
          if($found===null)fail('Day count row not found.',404);
          array_splice($l['count_rows'],$found,1);
        }else{
          $label=trim((string)($_POST['label']??''));
          $label=preg_replace('/\s+/u',' ',$label)??$label;
          if(function_exists('mb_substr'))$label=mb_substr($label,0,80,'UTF-8');else $label=substr($label,0,80);
          $start=(string)($_POST['start_date']??'');
          if($label===''||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$start)||$start<$l['start_date']||$start>gmdate('Y-m-d'))fail('Enter a label and a date on this library timeline.');
          $startDay=((string)($_POST['start_day']??'0'))==='1'?1:0;
          if($rid===''){$l['count_rows'][]=['id'=>new_id('row'),'label'=>$label,'start_date'=>$start,'start_day'=>$startDay];}
          else{$found=null;foreach($l['count_rows'] as $i=>$row)if(($row['id']??'')===$rid)$found=$i;if($found===null)fail('Day count row not found.',404);$l['count_rows'][$found]['label']=$label;$l['count_rows'][$found]['start_date']=$start;$l['count_rows'][$found]['start_day']=$startDay;}
        }
        $l['revision']++;
        if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$back)||$back<$l['start_date']||$back>gmdate('Y-m-d'))$back=$l['start_date'];
        $redirect.='&library='.$libId.'&date='.$back;
      }
      else fail('Unknown action.');
      save_data($d);$_SESSION['flash']='Changes saved.';
      if(!str_contains($redirect,'view='))$redirect.=(str_contains($redirect,'?')?'&':'?').'view='.((($_GET['view']??'')==='gallery')?'gallery':'day');
      header('Location: '.$redirect);exit;
    } catch(Throwable $e){fail('Unable to complete request: '.$e->getMessage(),500);}
}

if(in_array($action,['media','avatar','avatar-generic','avatar-placeholder','sync-manifest','snapshot','replay','offline-plan'],true)&&!$authed)fail('Authentication required.',401);
if($action==='avatar'){
    $d=load_data();$p=patient_profile($d);$file=basename((string)$p['avatar']);
    if(!preg_match('/^[A-Za-z0-9._-]+\.(svg|png|jpe?g|webp)$/',$file))fail('Avatar unavailable.',404);
    $path="$patientDir/$file";$real=realpath($path);$base=realpath($patientDir);
    if(!$real||!$base||!str_starts_with($real,$base.DIRECTORY_SEPARATOR)||!is_file($real))fail('Avatar unavailable.',404);
    $ext=strtolower(pathinfo($file,PATHINFO_EXTENSION));
    $mimes=['svg'=>'image/svg+xml','png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webp'=>'image/webp'];
    header('Content-Type: '.($mimes[$ext]??'application/octet-stream'));header('Content-Length: '.filesize($real));header('Cache-Control: private, max-age=86400');header('X-Content-Type-Options: nosniff');readfile($real);exit;
}
if($action==='avatar-generic'){
    $g=strtolower((string)($_GET['gender']??''))==='male'?'male':'female';
    $png=placeholders_dir().'/'.$g.'.png';
    $svg=placeholders_dir().'/'.$g.'.svg';
    $path=is_file($png)?$png:(is_file($svg)?$svg:'');
    if($path==='')fail('Portrait unavailable.',404);
    $pngFile=$path===$png;
    header('Content-Type: '.($pngFile?'image/png':'image/svg+xml'));header('Content-Length: '.filesize($path));header('Cache-Control: private, max-age=86400');header('X-Content-Type-Options: nosniff');readfile($path);exit;
}
if($action==='avatar-placeholder'){
    $file=basename((string)($_GET['file']??''));
    if(!in_array($file,placeholder_avatar_files(),true))fail('Portrait unavailable.',404);
    $path=placeholder_avatars_dir().'/'.$file;
    header('Content-Type: image/png');header('Content-Length: '.filesize($path));header('Cache-Control: private, max-age=86400');header('X-Content-Type-Options: nosniff');readfile($path);exit;
}
if($action==='media'){$d=load_data();$pid=(string)($_GET['id']??'');foreach($d['libraries'] as $l)foreach($l['wounds'] as $w)foreach($w['updates'] as $date=>$u)foreach($u['photos'] as $p)if($p['id']===$pid){$path="$patientDir/libraries/{$l['id']}/wounds/{$w['id']}/$date/{$p['filename']}";if(!is_file($path))fail('Media unavailable.',404);header('Content-Type: '.$p['mime']);header('Content-Length: '.filesize($path));header('Cache-Control: private, max-age=31536000, immutable');header('X-Content-Type-Options: nosniff');readfile($path);exit;}fail('Media not found.',404);}
if($action==='snapshot'){header('Content-Type: application/json');echo json_encode(load_data(),JSON_UNESCAPED_SLASHES);exit;}
if($action==='sync-manifest'){$d=load_data();$media=[];$bytes=0;foreach($d['libraries'] as $l)foreach($l['wounds'] as $w)foreach($w['updates'] as $u)foreach($u['photos'] as $p){$url='index.php?action=media&patient='.rawurlencode(active_patient_id()).'&id='.$p['id'].'&v='.$l['revision'];$media[]=['id'=>$p['id'],'url'=>$url,'bytes'=>$p['bytes']??0];$bytes+=$p['bytes']??0;}header('Content-Type: application/json');echo json_encode(['patient_id'=>active_patient_id(),'revision'=>$d['revision'],'generated_at'=>now(),'snapshot_url'=>'index.php?action=snapshot&patient='.rawurlencode(active_patient_id()).'&v='.$d['revision'],'media'=>$media,'photo_count'=>count($media),'total_bytes'=>$bytes]);exit;}
if($action==='offline-plan'){
    global $root,$account;$dir=$root.'/patients';$only=(string)($_GET['only']??'');$today=gmdate('Y-m-d');$out=[];
    foreach(scandir($dir)?:[] as $id){
        if($id==='.'||$id==='..'||!safe_id($id)||!is_file("$dir/$id/record.json"))continue;
        if(is_array($account)&&!account_can_access($account,$id))continue;
        if($only!==''&&$only!==$id)continue;
        $raw=@file_get_contents("$dir/$id/record.json");$rec=$raw===false?null:json_decode($raw,true);if(!is_array($rec))continue;
        $profile=patient_profile($rec);$q='patient='.rawurlencode($id);
        $pages=['index.php?'.$q];$media=[];$bytes=0;$seen=[];
        foreach(($rec['libraries']??[]) as $l){
            $lq=$q.'&library='.rawurlencode((string)$l['id']);$start=(string)($l['start_date']??$today);
            $pages[]='index.php?'.$lq.'&view=day';$pages[]='index.php?'.$lq.'&view=gallery';
            $dates=[$start=>1,$today=>1];
            foreach(array_keys(is_array($l['day_notes']??null)?$l['day_notes']:[]) as $dt)$dates[(string)$dt]=1;
            foreach(($l['wounds']??[]) as $w)foreach(($w['updates']??[]) as $dt=>$u){
                $dates[(string)$dt]=1;
                foreach(($u['photos']??[]) as $ph){
                    $b=(int)($ph['bytes']??0);if($b<=0){$f="$dir/$id/libraries/{$l['id']}/wounds/{$w['id']}/$dt/".($ph['filename']??'');$b=is_file($f)?(int)filesize($f):0;}
                    $mu='index.php?action=media&'.$q.'&id='.rawurlencode((string)$ph['id']).'&v='.(int)($l['revision']??0);if(isset($seen[$mu]))continue;$seen[$mu]=1;
                    $media[]=['url'=>$mu,'bytes'=>$b];$bytes+=$b;
                }
            }
            ksort($dates);
            foreach(array_keys($dates) as $dt)if(preg_match('/^\d{4}-\d{2}-\d{2}$/',(string)$dt)&&$dt>=$start&&$dt<=$today)$pages[]='index.php?'.$lq.'&date='.$dt.'&view=day';
            $pages[]='index.php?'.$lq.'&date='.$today.'&view=gallery';
        }
        $out[]=['id'=>$id,'name'=>(string)($profile['name']??$id),'revision'=>(int)($rec['revision']??0),'snapshot_url'=>'index.php?action=snapshot&'.$q.'&v='.(int)($rec['revision']??0),'pages'=>array_values(array_unique($pages)),'media'=>$media,'photo_count'=>count($media),'photo_bytes'=>$bytes];
    }
    header('Content-Type: application/json');header('Cache-Control: no-store');
    $assetBytes=0;foreach([placeholder_avatars_dir(),placeholders_dir()] as $ad)foreach(array_merge(glob($ad.'/*.png')?:[],glob($ad.'/*.svg')?:[]) as $af)$assetBytes+=(int)filesize($af);
    echo json_encode(['version'=>APP_VERSION,'generated_at'=>now(),'page_bytes_estimate'=>strlen(css())+strlen(js())+60000,'asset_bytes_estimate'=>$assetBytes,'shell'=>['index.php',app_asset_url('index.php?action=manifest'),app_asset_url('index.php?action=icon&size=192&format=png'),app_asset_url('index.php?action=icon&size=512&format=png'),app_asset_url('index.php?action=icon&size=512'),app_asset_url('index.php?action=offline-plan')],'patients'=>$out],JSON_UNESCAPED_SLASHES);exit;
}
if($action==='replay'){fail('Use the online forms to review and apply pending changes.',409);}

$csrf=$_SESSION['csrf']??'';$loginError=$_SESSION['login_error']??'';unset($_SESSION['login_error']);$flash=$_SESSION['flash']??'';unset($_SESSION['flash']);
if(!$authed): ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><title>Sign in · <?=APP_NAME?></title><style><?=css()?></style></head><body><a class="skip-link" href="#main">Skip to main content</a><main id="main" class="login" tabindex="-1"><section class="login-card"><div class="brandmark" aria-hidden="true">+</div><p class="eyebrow">Clinical recordkeeping demo</p><h1><?=APP_NAME?></h1><p class="muted">Sign in to review longitudinal wound records.</p><?php if($loginError):?><div class="alert" role="alert" id="login-error"><?=h($loginError)?></div><?php endif?><form method="post"<?=$loginError?' aria-describedby="login-error"':''?>><input type="hidden" name="op" value="login"><input type="hidden" name="return_to" value="<?=h(current_page_url())?>"><label>Username<input name="username" autocomplete="username" required></label><label>Password<input name="password" type="password" autocomplete="current-password" required></label><button type="submit">Sign in</button></form><div class="demo"><strong>Demo-only credentials</strong><button type="button" class="demo-row" data-user="admin" data-pass="password"><span class="demo-cred"><code>admin</code> / <code>password</code></span><small>Sample Patient</small></button></div></section></main><?=app_footer()?><script>document.querySelectorAll('.demo-row').forEach(function(btn){btn.addEventListener('click',function(){var f=document.querySelector('form');var u=f.querySelector('[name=username]');var p=f.querySelector('[name=password]');u.value=btn.dataset.user;p.value=btn.dataset.pass;u.focus()});});</script></body></html><?php exit;endif;
$d=load_data();$profile=patient_profile($d);$patient=isset($_GET['patient']);$view=(($_GET['view']??'')==='gallery')?'gallery':'day';$galleryOrder=gallery_order();$selectedId=(string)($_GET['library']??($d['libraries'][0]['id']??''));$selected=null;foreach($d['libraries'] as $l)if($l['id']===$selectedId)$selected=$l;if($selected){$date=(string)($_GET['date']??'');if($date===''||$date<$selected['start_date']||$date>gmdate('Y-m-d'))$date=latest_relevant_date($selected);}else{$date=gmdate('Y-m-d');}
?><!doctype html><html lang="en" data-revision="<?=h($d['revision'])?>" data-app-version="<?=APP_VERSION?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#164e63"><meta name="app-version" content="<?=APP_VERSION?>"><link rel="manifest" href="index.php?action=manifest&amp;v=<?=APP_VERSION?>"><title><?=APP_NAME?></title><style><?=css()?></style></head><body data-can-edit="<?=account_can_edit()?'1':'0'?>"><a class="skip-link" href="#main">Skip to main content</a><header class="topbar"><a class="wordmark" href="index.php"><span aria-hidden="true">+</span><?=APP_NAME?></a><div class="top-actions"><span class="offline-group top-offline"><button type="button" id="offlineModeBtn" class="offline-mode" data-offline-toggle aria-pressed="false" title="Offline mode"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 18h10.5a4.5 4.5 0 0 0 .6-8.96A6 6 0 0 0 6.6 8.2 4.9 4.9 0 0 0 7 18z"/><path d="M3 3l18 18"/></svg><span>Offline mode</span><small data-offline-chip>Off</small></button><button type="button" class="info-i" data-offline-info aria-haspopup="dialog" aria-controls="offline-info" aria-label="What is Offline mode?">i</button></span><span class="nav-sep" aria-hidden="true"></span><button type="button" id="reviewPending" class="ghost small" hidden>Review and sync 0 changes</button><?php if(account_can_edit()):?><button type="button" id="editMode" class="edit-mode" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zm17.71-10.21a1 1 0 0 0 0-1.41l-2.34-2.34a1 1 0 0 0-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg><span>Edit Mode</span><small>Off</small></button><?php endif?><span id="network" class="status" role="status" aria-live="polite">Online</span><form method="post"><input type="hidden" name="op" value="logout"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><button class="ghost" type="submit">Log out</button></form></div></header><?php if($flash):?><div class="toast" role="status"><?=h($flash)?></div><?php endif?><main id="main" class="app" tabindex="-1">
<?=account_modal($account,$csrf,current_page_url())?><?=account_can_edit()?edit_mode_bar():''?><?php if(!$patient):?><section class="pagehead"><div><p class="eyebrow">Workspace</p><h1>Patients</h1></div></section><?=patient_picker(patient_records(),$csrf)?>
<?php else:?><nav class="crumb" aria-label="Breadcrumb"><a href="index.php">Patients</a><span aria-hidden="true">/</span><strong><?=h($profile['name'])?></strong></nav><?=patient_facts_compact($profile)?><?=account_can_edit()?patient_edit_dialog($profile,$csrf,(int)$d['revision'],current_page_url()):''?><div class="layout"><aside class="sidebar"><div class="side-title"><div><p class="eyebrow">Progress libraries</p><h2><?=h($profile['name'])?></h2></div><div class="side-title-actions"><button type="button" class="ghost sidebar-toggle" id="sidebar-toggle" aria-expanded="true" aria-controls="sidebar-body">Hide libraries</button><?php if(account_can_edit()):?><button type="button" class="iconbtn" onclick="showModal('library-new')" aria-label="Add progress library">+</button><?php endif?></div></div><div class="sidebar-body" id="sidebar-body"><div class="library-list"><?php foreach($d['libraries'] as $l):?><a class="library-item <?=$l['id']===$selectedId?'selected':''?>" <?=$l['id']===$selectedId?'aria-current="page"':''?> href="?patient=<?=h($patientId)?>&library=<?=h($l['id'])?>&view=<?=h($view)?>"><span><strong><?=h($l['name'])?></strong><small><?=h($l['type']==='Custom'?$l['custom_type']:$l['type'])?> · <?=h($l['start_date'])?></small></span><?php if(count($l['notes'])):?><span class="note-badge library-note-badge"><span aria-hidden="true">Notes</span><b aria-hidden="true"><?=count($l['notes'])?></b><span class="sr-only"><?=count($l['notes'])?> notes</span></span><?php endif?></a><?php endforeach?></div><button type="button" id="syncButton" class="sync-card" data-count="<?=sync_count($d)?>"><strong>Sync all to this device</strong><span>Private offline copy · <b><?=sync_count($d)?> photos</b></span></button><div id="syncInfo" class="muted tiny" role="status" aria-live="polite"></div></div></aside>
<section class="content"><?php if(!$selected):?><div class="empty"><h2>No progress library</h2><p>Add a library to begin.</p></div><?php else:$notes=$selected['notes'];?><div id="day-notes-slot"><?=selected_day_notes_banner($selected,$date)?></div><article class="library-head <?=count($notes)?'noted':''?>"><div><span class="type"><?=h($selected['type']==='Custom'?$selected['custom_type']:$selected['type'])?></span><h1><?=h($selected['name'])?></h1><p><?=h($selected['description'])?></p><small>Tracking since <?=h(date('M j, Y',strtotime($selected['start_date'])))?> · Revision <?=h($selected['revision'])?></small></div><div class="head-buttons"><?=notes_trigger('notes-library',count($notes))?><?php if(account_can_edit()):?><button type="button" class="ghost" onclick="showModal('library-edit')">Edit library</button><form method="post" onsubmit="return confirm('Delete this library and all its records?')"><input type="hidden" name="op" value="library_delete"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="library_id" value="<?=h($selectedId)?>"><button class="danger ghost" type="submit">Delete library</button></form><?php endif?></div></article>
<?=view_switch($selected,$date,$view),timeline($selected,$date,$view)?>
<p id="date-view-status" class="sr-only" aria-live="polite"></p><div id="date-view"><?=$view==='gallery'?gallery_view($selected,$date,$csrf,$galleryOrder):day_view($selected,$date,$csrf)?></div>
<div class="section-title"><h2>Wound list</h2><?php if(account_can_edit()):?><button type="button" class="ghost" onclick="showModal('wound-new')">Add wound</button><?php endif?></div><div class="manage-list"><?php foreach($selected['wounds'] as $w):?><div><span><strong><?=h($w['name'])?></strong><small><?=h($w['location'])?> · <?=$w['active']?'Active':'Inactive — history retained'?></small></span><?php if(account_can_edit()):?><span class="row"><button type="button" class="ghost small" onclick="showModal('wound-<?=h($w['id'])?>')">Edit <?=h($w['name'])?></button><form method="post" onsubmit="return confirm('Delete this wound, its history, and photos?')"><?=hidden($csrf,$selectedId,$w['id'])?><input type="hidden" name="op" value="wound_delete"><button class="danger ghost small" type="submit">Delete <?=h($w['name'])?></button></form></span><?php endif?></div><?php endforeach?></div>
<div id="library-dialogs"><?=modals($selected,$csrf,$date)?></div><?=note_filter_help_modal()?><?=photo_lightbox()?><?php endif?></section></div><?php endif?></main><?=app_footer()?><?=pwa_controls()?><?=offline_mode_ui()?><script><?=js()?></script></body></html>
<?php
function hidden(string $csrf,string $lib,string $w='',string $date=''):string{return '<input type="hidden" name="csrf" value="'.h($csrf).'"><input type="hidden" name="library_id" value="'.h($lib).'">'.($w?'<input type="hidden" name="wound_id" value="'.h($w).'">':'').($date?'<input type="hidden" name="date" value="'.h($date).'">':'');}
function app_footer():string{return '<footer><span>Clinical viewer for post op wounds, pressure injuries, and moles</span><small>Not HIPAA compliant. We do not take responsibility. Internal testing only.</small><a class="footer-maker" href="https://www.linkedin.com/in/weng-fung/" target="_blank" rel="noopener noreferrer">App made by Weng, ICU RN and Software Engineer</a></footer>';}
function offline_mode_ui():string{return '<dialog id="offline-info" class="pwa-dialog offline-info" aria-labelledby="offline-info-title"><button type="button" class="close" data-close aria-label="Close">×</button><h2 id="offline-info-title">Offline mode</h2><svg class="offline-art" viewBox="0 0 280 170" role="img" aria-labelledby="offline-art-title"><title id="offline-art-title">A doctor in a clinic holding a tablet. The clinic Wi-Fi is crossed out, and the tablet still shows the saved record.</title><rect width="280" height="170" fill="#eef5f3"/><rect x="0" y="138" width="280" height="32" fill="#dbe8e4"/><rect x="18" y="20" width="74" height="56" rx="6" fill="#fff" stroke="#bfd3ce" stroke-width="2"/><path d="M55 30v36M37 48h36" stroke="#d64550" stroke-width="9" stroke-linecap="round"/><text x="55" y="92" text-anchor="middle" font-size="11" font-weight="700" fill="#4d6166" font-family="system-ui,sans-serif">CLINIC</text><rect x="20" y="104" width="54" height="34" rx="4" fill="#cfe0dc"/><rect x="26" y="96" width="42" height="10" rx="3" fill="#b9cfca"/><g transform="translate(222 44)"><circle r="30" fill="#fff" stroke="#a12a38" stroke-width="4"/><path d="M-17 -3a24 24 0 0 1 34 0M-11 4a15 15 0 0 1 22 0M-5 11a6 6 0 0 1 10 0" fill="none" stroke="#4d6166" stroke-width="4" stroke-linecap="round"/><circle cy="17" r="3" fill="#4d6166"/><path d="M-21 -21L21 21" stroke="#a12a38" stroke-width="5" stroke-linecap="round"/></g><text x="222" y="92" text-anchor="middle" font-size="10" font-weight="700" fill="#a12a38" font-family="system-ui,sans-serif">NO INTERNET</text><path d="M124 168l4-62q2-16 18-20h20q16 4 18 20l4 62z" fill="#fff" stroke="#164e63" stroke-width="2.5"/><path d="M146 86l10 18 10-18" fill="#5fb3a6" stroke="#164e63" stroke-width="2"/><path d="M156 104v64" stroke="#164e63" stroke-width="2"/><circle cx="156" cy="62" r="17" fill="#f1c9a5" stroke="#164e63" stroke-width="2.5"/><path d="M139 58q2-18 17-18t17 18q-6-8-17-8t-17 8z" fill="#3b2a20"/><circle cx="150" cy="63" r="1.8" fill="#163238"/><circle cx="162" cy="63" r="1.8" fill="#163238"/><path d="M151 70q5 4 10 0" fill="none" stroke="#163238" stroke-width="1.8" stroke-linecap="round"/><path d="M144 88q-6 22 8 30M168 88q6 22-8 30" fill="none" stroke="#163238" stroke-width="2"/><circle cx="156" cy="121" r="4" fill="#163238"/><rect x="176" y="104" width="40" height="52" rx="6" fill="#164e63" transform="rotate(-8 196 130)"/><rect x="181" y="110" width="30" height="40" rx="3" fill="#fff" transform="rotate(-8 196 130)"/><path d="M188 131l6 6 11-13" fill="none" stroke="#2f8f5b" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" transform="rotate(-8 196 130)"/><path d="M182 118q-8 6-10 16" fill="none" stroke="#164e63" stroke-width="2.5"/></svg><p class="offline-lead">Want to show clinical information to your doctor?</p><p><strong>Going somewhere without Wi-Fi, like a clinic that doesn’t share internet?</strong> Turn this on first while you’re still online. Everything gets saved to this device so the app keeps working.</p><ul class="offline-points"><li>While it’s on, every page and photo opens from this device, even if a network is nearby. Nothing hangs on a dead connection.</li><li>Changes you make while it’s on stay on this device as pending. Turn it off when you have internet again to review and sync them.</li><li>Photos take space. Save only the patients you need.</li></ul><div class="row"><button type="button" class="ghost" data-close>Got it</button></div></dialog><dialog id="offline-dialog" class="pwa-dialog offline-dialog" aria-labelledby="offline-dialog-title"><button type="button" class="close" data-close aria-label="Close">×</button><h2 id="offline-dialog-title">Turn on Offline mode</h2><p>Choose which patients to save to this device. The app, the front page and each patient’s pages, records and photos are saved.</p><fieldset class="offline-patient-list"><legend class="sr-only">Patients to save</legend><div id="offline-patients"><p class="muted tiny">Checking what needs saving…</p></div></fieldset><p id="offline-estimate" class="offline-estimate" aria-live="polite"></p><p id="offline-warning" class="offline-warn" role="alert" hidden></p><progress id="offline-progress" class="offline-progress" max="1" value="0" hidden></progress><p id="offline-progress-text" class="muted tiny" role="status" aria-live="polite"></p><details id="offline-failures" class="offline-failures" hidden><summary></summary><ul></ul></details><p class="muted tiny">Privacy: records and full-size photos are stored unencrypted in this browser. Do not use a shared or public device.</p><div class="row"><button type="button" id="offline-start" class="offline-start">Save and turn on</button><button type="button" class="ghost" data-close>Cancel</button></div></dialog>';}
function pwa_controls():string{return '<section id="pwa-actions" class="pwa-actions" data-app-name="'.h(APP_NAME).'" aria-label="App installation" hidden><span class="pwa-actions-label">App</span><button type="button" id="pwa-install" class="pwa-action" hidden>Install/Open</button><button type="button" id="pwa-open" class="pwa-action" hidden>Open</button><button type="button" id="pwa-uninstall" class="pwa-action" hidden>Uninstall</button><span class="pwa-sep" aria-hidden="true">|</span><button type="button" id="pwa-cache" class="pwa-action">Cache</button><span id="pwa-status" class="sr-only" role="status" aria-live="polite"></span></section><dialog id="pwa-install-help" class="pwa-dialog" aria-labelledby="pwa-install-help-title"><button type="button" class="close" onclick="this.closest(\'dialog\').close()" aria-label="Close">×</button><h2 id="pwa-install-help-title">Install or open this app</h2><p id="pwa-install-help-copy"></p><p class="muted tiny">Installing the app does not create an offline patient copy. Use Sync all to this device for that separate, private action.</p><div class="row"><button type="button" class="ghost" onclick="this.closest(\'dialog\').close()">Close</button></div></dialog><dialog id="pwa-uninstall-confirm" class="pwa-dialog" aria-labelledby="pwa-uninstall-confirm-title"><button type="button" class="close" onclick="this.closest(\'dialog\').close()" aria-label="Close">×</button><h2 id="pwa-uninstall-confirm-title">Remove this app</h2><p id="pwa-uninstall-copy"></p><p class="muted tiny">Removing the app icon and clearing this viewer\'s offline patient copy are separate actions. Use Clear device copy if you also want to remove locally stored records and photos.</p><div class="row"><button type="button" id="pwa-uninstall-confirm-button" class="ghost">I removed it</button><button type="button" class="ghost" onclick="this.closest(\'dialog\').close()">Close</button></div></dialog><dialog id="pwa-cache-dialog" class="pwa-dialog cache-dialog" aria-labelledby="pwa-cache-title"><button type="button" class="close" onclick="this.closest(\'dialog\').close()" aria-label="Close">×</button><h2 id="pwa-cache-title">App cache</h2><dl class="cache-facts"><div><dt>Last cached</dt><dd id="pwa-cache-date">Checking…</dd></div><div><dt>App version</dt><dd><code>'.h(APP_VERSION).'</code></dd></div></dl><p class="muted tiny" id="pwa-cache-note"></p><section class="offline-cache-slot" aria-labelledby="offline-cache-title"><div class="offline-cache-head"><h3 id="offline-cache-title">Offline mode</h3><span class="offline-group"><button type="button" class="offline-mode big" data-offline-toggle aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 18h10.5a4.5 4.5 0 0 0 .6-8.96A6 6 0 0 0 6.6 8.2 4.9 4.9 0 0 0 7 18z"/><path d="M3 3l18 18"/></svg><span>Offline mode</span><small data-offline-chip>Off</small></button><button type="button" class="info-i" data-offline-info aria-haspopup="dialog" aria-controls="offline-info" aria-label="What is Offline mode?">i</button></span></div><dl class="cache-facts offline-facts"><div><dt>Status</dt><dd data-offline-fact="status">Off</dd></div><div><dt>Last saved</dt><dd data-offline-fact="at">Never</dd></div><div><dt>Items</dt><dd data-offline-fact="items">0</dd></div><div><dt>Size</dt><dd data-offline-fact="bytes">0 MB</dd></div><div><dt>Patients</dt><dd data-offline-fact="patients">None</dd></div></dl><p class="muted tiny" data-offline-fact="note">When on, the app answers every request from this device, the front page included.</p><div class="row"><button type="button" class="ghost" data-offline-update hidden>Update offline copy</button></div></section><h3 class="cache-help-title">Clear the cache</h3><details class="cache-help" data-env="ios-safari"><summary><span>iPad / iPhone Safari</span><b class="cache-detected" hidden>Detected</b></summary><ol><li>Open Settings › Apps › Safari (older iOS: Settings › Safari).</li><li>Tap Advanced › Website Data.</li><li>Search for this site’s address, swipe left on it and tap Delete.</li><li>Return to Safari and reload the page.</li></ol></details><details class="cache-help" data-env="ios-pwa"><summary><span>iPad / iPhone Home Screen app</span><b class="cache-detected" hidden>Detected</b></summary><ol><li>Swipe up to the App Switcher and swipe this app away, then reopen it. This picks up most updates.</li><li>If it still looks old: touch and hold the app icon › Remove App › Delete from Home Screen.</li><li>Open the site in Safari, tap Share › Add to Home Screen, then sign in again. This also removes the app’s offline patient copy.</li></ol></details><details class="cache-help" data-env="mac-safari"><summary><span>macOS Safari</span><b class="cache-detected" hidden>Detected</b></summary><ol><li>Safari › Settings › Privacy › Manage Website Data…</li><li>Search for this site, select it and click Remove, then Done.</li><li>Reload with ⌥⌘R. (Or enable Settings › Advanced › Show features for web developers and use Develop › Empty Caches.)</li></ol></details><details class="cache-help" data-env="mac-chrome"><summary><span>macOS Chrome</span><b class="cache-detected" hidden>Detected</b></summary><ol><li>Click the site icon left of the address bar › Site settings.</li><li>Click Delete data (Usage section) and confirm.</li><li>Reload with ⇧⌘R.</li></ol></details><details class="cache-help" data-env="win-chrome"><summary><span>Windows Chrome</span><b class="cache-detected" hidden>Detected</b></summary><ol><li>Click the site icon left of the address bar › Site settings.</li><li>Click Delete data (Usage section) and confirm.</li><li>Reload with Ctrl+Shift+R (or Ctrl+F5).</li></ol></details><details class="cache-help" data-env="win-edge"><summary><span>Windows Edge</span><b class="cache-detected" hidden>Detected</b></summary><ol><li>Click the lock/site icon left of the address bar › Cookies and site data › Manage on-device site data.</li><li>Delete the entry for this site.</li><li>Reload with Ctrl+F5.</li></ol></details><details class="cache-help" data-env="firefox"><summary><span>Firefox (desktop)</span><b class="cache-detected" hidden>Detected</b></summary><ol><li>Click the lock icon left of the address bar › Clear cookies and site data… › Remove.</li><li>Reload with Ctrl+Shift+R (Mac: ⇧⌘R).</li></ol></details><details class="cache-help" data-env="android-chrome"><summary><span>Android Chrome</span><b class="cache-detected" hidden>Detected</b></summary><ol><li>Tap ⋮ › Settings › Site settings › All sites (or Data stored).</li><li>Find this site and tap Delete / Clear &amp; reset, then confirm.</li><li>Reopen the page (or the Home Screen app).</li></ol></details><p class="muted tiny">Clearing removes this site’s stored data on that device, including any synced offline patient copy. You will need to sign in again.</p><div class="row"><button type="button" id="pwa-cache-clear" class="ghost">Clear app cache now</button><button type="button" class="ghost" onclick="this.closest(\'dialog\').close()">Close</button></div></dialog>';}
function first_run_page(string $setupCsrf):void{?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><title>Set up · <?=APP_NAME?></title><style><?=css()?></style></head><body><main class="login" tabindex="-1"><section class="login-card"><div class="brandmark" aria-hidden="true">+</div><p class="eyebrow">First run</p><h1>Start with a sample patient pack</h1><p class="muted">No records or browser storage have been created yet. Create a local sample pack to explore the viewer.</p><form method="post"><input type="hidden" name="op" value="create_sample_pack"><input type="hidden" name="setup_csrf" value="<?=h($setupCsrf)?>"><button type="submit">Create sample patient pack</button></form><p class="muted tiny">This creates the local <code>storage/</code> folder and the demo sign-in account on this machine.</p></section></main><?=app_footer()?></body></html><?php exit;}
function sync_count(array $d):int{$n=0;foreach($d['libraries'] as $l)foreach($l['wounds'] as $w)foreach($w['updates'] as $u)$n+=count($u['photos']);return $n;}
function gallery_order():string{return (($_GET['gallery_order']??'')==='asc')?'asc':'desc';}
function note_filter_query():string{
    $query=trim((string)($_GET['note_filter']??''));
    return function_exists('mb_substr')?mb_substr($query,0,200,'UTF-8'):substr($query,0,200);
}
function note_text_matches_filter(string $noteText,string $query):bool{
    if($query==='')return true;
    if(function_exists('mb_stripos'))return mb_stripos($noteText,$query,0,'UTF-8')!==false;
    return stripos($noteText,$query)!==false;
}
function app_url(string $library,string $date,string $view='day',?string $galleryOrder=null):string{
    $url='?patient='.rawurlencode(active_patient_id()).'&library='.rawurlencode($library).'&date='.rawurlencode($date).'&view='.rawurlencode($view);
    if($view==='gallery')$url.='&gallery_order='.rawurlencode($galleryOrder??gallery_order());
    $filter=note_filter_query();
    if($filter!=='')$url.='&note_filter='.rawurlencode($filter);
    return $url;
}
function photo_count_on_date(array $l,string $ds):int{$n=0;foreach($l['wounds'] as $w)$n+=count($w['updates'][$ds]['photos']??[]);return $n;}
function notes_count_on_date(array $l,string $ds):int{
    $n=count($l['day_notes'][$ds]??[]);
    foreach($l['wounds'] as $w)$n+=count($w['day_notes'][$ds]??[]);
    return $n;
}
function note_search_text_on_date(array $l,string $ds):string{
    $texts=[];
    foreach(($l['day_notes'][$ds]??[]) as $note){$text=trim((string)($note['text']??''));if($text!=='')$texts[]=$text;}
    foreach($l['wounds'] as $w)foreach(($w['day_notes'][$ds]??[]) as $note){$text=trim((string)($note['text']??''));if($text!=='')$texts[]=$text;}
    return implode(' ',$texts);
}
function date_count_badge(string $label,int $count,string $noun):string{
    if($count<=0)return '';
    $words=$count===1?$noun:$noun.'s';
    return '<span class="note-badge date-'.strtolower($label).'"><svg class="note-badge-icon" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M3 3h18v14H7l-4 4V3zm4 5v2h10V8H7zm0 4v2h7v-2H7z"/></svg><b aria-hidden="true">'.$count.'</b><span class="sr-only">'.$count.' '.$words.'</span></span>';
}
function note_mark_icon():string{return '<svg class="note-mark" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M3 3h18v14H7l-4 4V3zm4 5v2h10V8H7zm0 4v2h7v-2H7z"/></svg>';}
function photo_dates_for_wound(array $w):array{$dates=[];foreach(($w['updates']??[]) as $date=>$update)if(!empty($update['photos']))$dates[]=$date;sort($dates);return $dates;}
function latest_relevant_date(array $l):string{
    $today=gmdate('Y-m-d');$start=$l['start_date'];$latestPhoto=null;$latestUpdate=null;
    foreach($l['wounds'] as $w){foreach(($w['updates']??[]) as $ds=>$u){
        if(!is_string($ds)||$ds<$start||$ds>$today)continue;
        if(!empty($u['photos'])&&($latestPhoto===null||$ds>$latestPhoto))$latestPhoto=$ds;
        if($latestUpdate===null||$ds>$latestUpdate)$latestUpdate=$ds;
    }}
    return $latestPhoto??$latestUpdate??($start>$today?$start:$today);
}
function photo_days(array $l,string $order='desc'):array{
    $days=[];
    foreach($l['wounds'] as $w){foreach(($w['updates']??[]) as $ds=>$u){
        $photos=$u['photos']??[];if(!$photos)continue;
        $days[$ds][]=['wound'=>$w,'notes'=>wound_notes_for($w,$ds),'photos'=>$photos];
    }}
    if($order==='asc')ksort($days);else krsort($days);
    return $days;
}
function photo_word(int $n):string{return $n.' photo'.($n===1?'':'s');}
function shot_word(int $n):string{return $n.' shot'.($n===1?'':'s');}
function pose_is_generic(?string $label):bool{
    $t=strtolower(trim((string)$label));
    return $t===''||in_array($t,['front','side','left','right','back','left side','right side','left-side','right-side','l','r'],true);
}
function photo_heading(array $p,int $i):string{
    $label=trim((string)($p['angle']??''));
    return pose_is_generic($label)?'Shot '.($i+1):$label;
}
function pencil_icon():string{return '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zm17.71-10.21a1 1 0 0 0 0-1.41l-2.34-2.34a1 1 0 0 0-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg>';}
function expand_icon():string{return '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M7 14H5v5h5v-2H7v-3zm-2-4h2V7h3V5H5v5zm12 7h-3v2h5v-5h-2v3zM14 5v2h3v3h2V5h-5z"/></svg>';}
function avatar_markup(array $p,string $class='avatar'):string{
    if(is_blank_avatar((string)($p['avatar']??'')))return '<span class="'.$class.' avatar-empty" role="img" aria-label="No portrait">'.blank_avatar_mark().'</span>';
    $src=app_asset_url('index.php?action=avatar&patient='.rawurlencode((string)$p['id']).'&file='.rawurlencode((string)$p['avatar']));
    $fallback=app_asset_url('index.php?action=avatar-generic&gender='.rawurlencode((string)($p['gender']??'Female')));
    return '<span class="'.$class.'"><img src="'.$src.'" data-fallback="'.h($fallback).'" onerror="this.onerror=null;this.src=this.dataset.fallback" alt="Portrait of '.h($p['name']).'"></span>';
}
function notes_trigger(string $id,int $count,string $kind='Notes'):string{
    if($id==='notes-library'&&$kind==='Notes')$kind='Library notes';
    $has=$count>0;
    $label=$has?$kind:'No Notes';
    $aria=$has?($count===1?'1 note':$count.' notes'):'No notes';
    if($kind==='Day notes')$aria=$has?($count===1?'1 day note':$count.' day notes'):'No day notes';
    if($kind==='Wound notes')$aria=$has?($count===1?'1 wound note':$count.' wound notes'):'No wound notes';
    if($kind==='Library notes')$aria=$has?($count===1?'1 library note':$count.' library notes'):'No library notes';
    return '<button type="button" class="notes-btn '.($has?'has-notes':'no-notes').'" onclick="showModal(\''.h($id).'\')" aria-label="'.$aria.'"><span>'.$label.'</span>'.($has?'<b aria-hidden="true">'.$count.'</b>':'').'</button>';
}
function kg_to_lb(float $kg):float{return round($kg*2.2046226218,1);}
function weight_control(float $kg):string{
    $kgLabel=number_format($kg,1,'.','').' kg';
    $lb=kg_to_lb($kg);
    return '<div class="weight-control" data-kg="'.h(number_format($kg,1,'.','')).'" data-lb="'.h(number_format($lb,1,'.','')).'"><span class="weight-value">'.$kgLabel.'</span><span class="unit-toggle" role="group" aria-label="Body weight unit"><button type="button" class="unit-btn" data-unit="kg" aria-pressed="true" aria-label="Show weight in kilograms">kg</button><button type="button" class="unit-btn" data-unit="lb" aria-pressed="false" aria-label="Show weight in pounds">lb</button></span></div>';
}
function patient_facts(array $p):string{
    $age=(int)$p['age'];
    return '<dl class="patient-meta"><div class="patient-diagnosis"><dt>Dx</dt><dd>'.h($p['diagnosis']).'</dd></div><div><dt>Account number</dt><dd>'.h($p['account_number']).'</dd></div><div><dt>Age</dt><dd>'.$age.' year'.($age===1?'':'s').'</dd></div>'.($p['height']!==''?'<div><dt>Height</dt><dd>'.h($p['height']).'</dd></div>':'').'<div><dt>Gender</dt><dd>'.h($p['gender']).'</dd></div><div><dt>Body weight</dt><dd>'.weight_control((float)$p['weight_kg']).'</dd></div></dl>';
}
function patient_facts_compact(array $p):string{
    $age=(int)$p['age'];
    $edit=account_can_edit()?'<button type="button" class="ghost patient-facts-edit" onclick="showModal(\'patient-edit\')">Edit</button>':'';
    return '<div class="patient-facts">'.avatar_markup($p,'avatar compact-avatar').'<span><strong>Account number</strong> '.h($p['account_number']).'</span><span><strong>Age</strong> '.$age.' year'.($age===1?'':'s').'</span>'.($p['height']!==''?'<span><strong>Height</strong> '.h($p['height']).'</span>':'').'<span><strong>Gender</strong> '.h($p['gender']).'</span><span class="patient-facts-weight"><strong>Body weight</strong> '.weight_control((float)$p['weight_kg']).'</span>'.$edit.'</div>';
}
function patient_edit_dialog(array $p,string $csrf,int $revision,string $returnTo):string{
    $kg=number_format((float)$p['weight_kg'],1,'.','');
    $genders=['Female','Male'];
    if(!in_array((string)$p['gender'],$genders,true))$genders[]=(string)$p['gender'];
    $genderOpts='';
    foreach($genders as $gender)$genderOpts.='<option'.($gender===(string)$p['gender']?' selected':'').'>'.h($gender).'</option>';
    $currentAvatar=basename((string)$p['avatar']);
    $usingPlaceholder=in_array($currentAvatar,placeholder_avatar_files(),true);
    $usingBlank=is_blank_avatar($currentAvatar);
    $pickerCurrent=$usingBlank?'blank':($usingPlaceholder?$currentAvatar:'');
    return dialog_start('patient-edit','Edit patient')
        .'<form method="post" enctype="multipart/form-data"><input type="hidden" name="op" value="patient_save"><input type="hidden" name="csrf" value="'.h($csrf).'"><input type="hidden" name="patient" value="'.h($p['id']).'"><input type="hidden" name="expected_revision" value="'.h((string)$revision).'"><input type="hidden" name="return_to" value="'.h($returnTo).'">'
        .'<div class="avatar-editor" data-avatar-editor><div class="avatar-choices"><p class="avatar-choices-label">Portrait</p><label class="check avatar-keep"><input type="radio" name="avatar_choice" value="keep"'.(($usingPlaceholder||$usingBlank)?'':' checked').'>'.avatar_markup($p,'avatar compact-avatar').'<span>Keep current portrait</span></label>'.placeholder_avatar_picker($pickerCurrent).'<label class="check"><input type="radio" name="avatar_choice" value="upload"> Upload a portrait</label><label>JPEG, PNG, or WebP, up to 15 MB<input type="file" name="avatar" accept="image/jpeg,image/png,image/webp"></label></div></div>'
        .'<label>Name<input name="name" value="'.h($p['name']).'" maxlength="80" required autocomplete="name"></label>'
        .'<label>Account number<input name="account_number" value="'.h($p['account_number']).'" maxlength="40" autocomplete="off"></label>'
        .'<label>Age<input name="age" type="number" min="0" max="130" step="1" inputmode="numeric" value="'.h((string)(int)$p['age']).'" required></label>'
        .'<label>Height<input name="height" value="'.h($p['height']).'" maxlength="40" placeholder="For example: 5 ft 6 in"></label>'
        .'<label>Gender<select name="gender" required>'.$genderOpts.'</select></label>'
        .'<label>Body weight<span class="weight-editor" data-weight-editor><input name="weight" type="number" min="0.5" max="1102" step="0.1" inputmode="decimal" value="'.h($kg).'" required><input type="hidden" name="weight_unit" value="kg"><span class="unit-toggle" role="group" aria-label="Body weight unit"><button type="button" class="unit-btn" data-weight-unit="kg" aria-pressed="true">kg</button><button type="button" class="unit-btn" data-weight-unit="lb" aria-pressed="false">lb</button></span></span></label>'
        .'<label>Diagnosis<textarea name="diagnosis" maxlength="400">'.h($p['diagnosis']).'</textarea></label>'
        .'<div class="row"><button type="submit">Save patient</button><button type="button" class="ghost" onclick="this.closest(\'dialog\').close()">Cancel</button></div></form></dialog>';
}
function patient_records():array{
    global $root,$account;$records=[];$dir=$root.'/patients';
    if(!is_dir($dir))return $records;
    $ids=[];
    foreach(scandir($dir)?:[] as $id){
        if($id==='.'||$id==='..'||!safe_id($id)||!is_file("$dir/$id/record.json"))continue;
        if(is_array($account)&&!account_can_access($account,$id))continue;
        $ids[]=$id;
    }
    usort($ids,static function(string $a,string $b):int{
        if($a===DEFAULT_PATIENT_ID)return -1;
        if($b===DEFAULT_PATIENT_ID)return 1;
        return strcmp($a,$b);
    });
    foreach($ids as $id){
        $raw=@file_get_contents("$dir/$id/record.json");$record=$raw===false?null:json_decode($raw,true);
        if(!is_array($record))continue;$record['patient']=patient_profile($record);$records[]=$record;
    }
    return $records;
}
function patient_picker(array $records,string $csrf):string{
    $out='<div class="patient-picker">';
    foreach($records as $d){$p=patient_profile($d);$n=count($d['libraries']);$href='?patient='.rawurlencode($p['id']);$libs=$n.' progress librar'.($n===1?'y':'ies');$out.='<article class="patient-card" aria-labelledby="patient-name-'.h($p['id']).'"><a class="patient-open" href="'.$href.'">'.avatar_markup($p).'<span class="patient-name"><strong id="patient-name-'.h($p['id']).'">'.h($p['name']).'</strong><small>'.$libs.'</small></span></a>'.patient_facts($p).'<a class="patient-go" href="'.$href.'">Open record <span aria-hidden="true">→</span></a></article>';}
    $have=array_map(fn(array $record)=>(string)($record['patient']['id']??''),$records);
    if(account_can_import())foreach(pipeline_available_patients() as $candidate){
        if(in_array($candidate['id'],$have,true))continue;
        $out.='<article class="patient-card patient-add-card"><p class="eyebrow">Available record</p><h2>Add '.h($candidate['name']).'</h2><p class="muted">Import this patient from the local photo pipeline.</p><form method="post"><input type="hidden" name="op" value="patient_import"><input type="hidden" name="pipeline_id" value="'.h($candidate['id']).'"><input type="hidden" name="csrf" value="'.h($csrf).'"><button type="submit">Import patient record</button></form></article>';
    }
    return $out.'</div>';
}
function selected_day_notes_banner(array $l,string $date):string{
    $notes=$l['day_notes'][$date]??[];
    if(!$notes)return '';
    $o='<section class="day-notes-panel" aria-label="Day notes"><p class="eyebrow">Day note · '.h(date('M j, Y',strtotime($date))).'</p>';
    foreach($notes as $note)$o.='<p class="note-entry">'.note_mark_icon().'<span>'.h($note['text']??'').'</span></p>';
    return $o.'</section>';
}
function view_switch(array $l,string $date,string $view):string{
    $day=app_url($l['id'],$date,'day');$gal=app_url($l['id'],$date,'gallery');
    return '<nav class="view-switch" aria-label="Library views"><a href="'.$day.'"'.($view==='day'?' aria-current="page"':'').'>Day record</a><a data-gallery-tab href="'.$gal.'"'.($view==='gallery'?' aria-current="page"':'').'>Photo gallery</a></nav>';
}
function photo_gallery(array $photos,array $w,array $l,string $date,string $csrf):string{
    $n=count($photos);if($n===0)return '';
    $uid='angles-'.h($w['id']).'-'.h($date);
    $photoDates=implode(',',photo_dates_for_wound($w));
    $canBrowseDates=count(photo_dates_for_wound($w))>1;
    $o='<div class="angle-set" data-mode="cycle" data-count="'.$n.'" data-date="'.h($date).'" data-photo-dates="'.h($photoDates).'" data-wound-id="'.h($w['id']).'" data-wound-name="'.h($w['name']).'" data-wound-description="'.h($w['location']).'" data-assessment="'.h(json_encode(assessment_of($w['updates'][$date]??null),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)).'">';
    $o.='<div class="wound-photo-meta">';
    if($canBrowseDates)$o.='<div class="photo-date-navigation card-date-navigation" role="group" aria-label="Photo dates for '.h($w['name']).'"><span>Dates with photos</span><div><button type="button" class="ghost small angle-date-prev">Previous date</button><button type="button" class="ghost small angle-date-next">Next date</button><div class="date-jump"><button type="button" class="ghost small date-jump-toggle" aria-expanded="false" aria-haspopup="menu" aria-label="More date options"><svg viewBox="0 0 12 12" width="12" height="12" aria-hidden="true"><path d="M2.5 4.5 6 8l3.5-3.5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></button><div class="date-jump-menu" role="menu" hidden><button type="button" role="menuitem" data-jump="first"><svg class="date-jump-icon" viewBox="0 0 12 12" width="12" height="12" aria-hidden="true"><path d="M3 2.5v7M9 2.5 5 6l4 3.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg><span>First</span><small></small></button><button type="button" role="menuitem" data-jump="last"><svg class="date-jump-icon" viewBox="0 0 12 12" width="12" height="12" aria-hidden="true"><path d="M9 2.5v7M3 2.5 7 6 3 9.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Last</span><small></small></button><p class="date-jump-span" aria-live="polite"></p></div></div></div></div>';
    else $o.='<span class="wound-photo-meta-spacer" aria-hidden="true"></span>';
    $o.=assessment_panel($w['updates'][$date]??null,$w['id'],$w['name']);
    $o.='</div>';
    $o.='<div class="angle-stage">';
    $o.=$n>1?'<button type="button" class="ghost angle-nav prev" aria-label="Previous shot of '.h($w['name']).'">Previous shot</button>':'<span class="angle-nav-spacer" aria-hidden="true"></span>';
    $o.='<div class="angle-frames" id="'.$uid.'">';
    foreach($photos as $i=>$p){
        $heading=photo_heading($p,$i);
        $caption=trim((string)($p['caption']??''));
        $clinical=strlen($caption)>50;
        $labelEdit=account_can_edit()?'<button type="button" class="ghost small photo-label-edit edit-only" onclick="showModal(\'photo-'.h($p['id']).'\')" aria-label="Edit name or description for '.h($heading).'">'.pencil_icon().'<span class="sr-only">Edit '.h($heading).'</span></button>':'';
        $o.='<figure'.($i===0?' class="is-current"':' hidden').' data-index="'.$i.'"><img src="index.php?action=media&patient='.rawurlencode(active_patient_id()).'&id='.h($p['id']).'&v='.$l['revision'].'" alt="'.h($heading).' of '.h($w['name']).'"><figcaption><span class="photo-label"><strong>'.h($heading).'</strong>'.($caption!==''&&!$clinical?'<small>'.h($caption).'</small>':'').'</span><span class="photo-view-actions">'.$labelEdit.'<button type="button" class="ghost small photo-expand" data-index="'.$i.'" aria-label="Expand '.h($heading).' of '.h($w['name']).'">'.expand_icon().'Expand</button></span></figcaption>'.($clinical?'<p class="photo-note">'.h($caption).'</p>':'').'</figure>';
    }
    $o.='</div>';
    $o.=$n>1?'<button type="button" class="ghost angle-nav next" aria-label="Next shot of '.h($w['name']).'">Next shot</button>':'<span class="angle-nav-spacer" aria-hidden="true"></span>';
    $o.='</div>';
    $o.='<div class="angle-toolbar"><p class="angle-status" aria-live="polite">'.($n>1?'Shot 1 of '.$n:'Shot 1').'</p>';
    if($n>1){
        $o.='<button type="button" class="ghost small angle-expand">Show all shots</button>';
        $o.='<button type="button" class="ghost small angle-collapse" hidden>Cycle shots</button>';
    }
    $o.='</div>';
    if($n>1){
        $o.='<div class="angle-dots" role="tablist" aria-label="Shots of '.h($w['name']).'">';
        foreach($photos as $i=>$p)$o.='<button type="button" role="tab" data-index="'.$i.'" aria-label="'.h(photo_heading($p,$i)).', '.($i+1).' of '.$n.'"'.($i===0?' aria-selected="true"':'').'>'.($i+1).'</button>';
        $o.='</div>';
    }
    $o.='</div>';
    return $o.photo_manage($photos,$w,$l,$date,$csrf);
}
function photo_manage(array $photos,array $w,array $l,string $date,string $csrf):string{
    if(!account_can_edit())return '';
    $n=count($photos);if($n===0)return '';
    $o='<details class="photo-manage edit-only"><summary>Manage photos</summary><ul>';
    foreach($photos as $i=>$p){
        $heading=photo_heading($p,$i);
        $o.='<li><span><strong>'.h($heading).'</strong>'.($p['caption']!==''?'<small>'.h($p['caption']).'</small>':'').'</span><div class="row photo-actions"><form method="post">'.hidden($csrf,$l['id'],$w['id'],$date).'<input type="hidden" name="op" value="photo_move"><input type="hidden" name="photo_id" value="'.h($p['id']).'"><button type="submit" class="ghost small" name="direction" value="left" aria-label="Move '.h($heading).' earlier" '.($i===0?'disabled':'').'>Earlier</button><button type="submit" class="ghost small" name="direction" value="right" aria-label="Move '.h($heading).' later" '.($i===$n-1?'disabled':'').'>Later</button></form><button type="button" class="ghost small" onclick="showModal(\'photo-'.h($p['id']).'\')">Edit label</button></div></li>';
    }
    return $o.'</ul></details>';
}
function assessment_fields(): array {
    return [
        'width'=>'Width',
        'depth'=>'Depth',
        'length'=>'Length',
        'periskin'=>'Periskin',
        'drainage'=>'Drainage',
        'smell'=>'Odor',
        'dressing'=>'Dressing',
        'treatment'=>'Treatment',
    ];
}
function assessment_of(?array $u): array {
    $src=is_array($u['assessment']??null)?$u['assessment']:[];
    $out=[];
    foreach(array_keys(assessment_fields()) as $k)$out[$k]=trim((string)($src[$k]??''));
    return $out;
}
function assessment_from_post(): array {
    $out=[];
    foreach(array_keys(assessment_fields()) as $k){
        $v=trim((string)($_POST['assess_'.$k]??''));
        if(strlen($v)>80)$v=substr($v,0,80);
        $out[$k]=$v;
    }
    return $out;
}
function assessment_filled(array $a): bool {
    foreach($a as $v)if($v!=='')return true;
    return false;
}
function assessment_clip(array $a,string $key,string $emptyLabel): array {
    $value=trim((string)($a[$key]??''));
    return ['label'=>$emptyLabel,'value'=>$value,'set'=>$value!==''];
}
function assessment_size_clip(array $a): array {
    $w=$a['width']??'';$d=$a['depth']??'';$l=$a['length']??'';
    $set=$w!==''||$d!==''||$l!=='';
    $part=static fn(string $v):string=>$v!==''?$v:'–';
    return ['label'=>'W×D×L','value'=>$set?$part($w).' × '.$part($d).' × '.$part($l):'','set'=>$set];
}
function assessment_panel(?array $u,string $woundId,string $woundName): string {
    $a=assessment_of($u);
    $clips=[
        assessment_size_clip($a),
        assessment_clip($a,'periskin','Periskin'),
        assessment_clip($a,'drainage','Drainage'),
        assessment_clip($a,'smell','Odor'),
        assessment_clip($a,'dressing','Dressing'),
        assessment_clip($a,'treatment','Tx'),
    ];
    $any=assessment_filled($a);
    $sr=[];
    foreach($clips as $c)$sr[]=$c['set']?$c['label'].' '.$c['value']:$c['label'].' not charted';
    $label=h('Assessment for '.$woundName.'. '.implode('. ',$sr));
    $class='assess-panel'.($any?' is-set':' is-empty');
    $o=account_can_edit()
        ? '<button type="button" class="'.$class.'" onclick="showModal(\'update-'.h($woundId).'\')" aria-label="'.$label.'">'
        : '<div class="'.$class.'" aria-label="'.$label.'">';
    foreach($clips as $c){
        $o.='<span class="assess-chip'.($c['set']?' is-set':' is-empty').'"><small>'.h($c['label']).'</small>';
        if($c['set'])$o.='<b>'.h($c['value']).'</b>';
        $o.='</span>';
    }
    return $o.(account_can_edit()?'</button>':'</div>');
}
function assessment_form(?array $u): string {
    $a=assessment_of($u);
    $o='<fieldset class="assess-fields"><legend>Assessment</legend><div class="assess-dim-header"><span class="assess-dim-title">W×D×L</span><span class="assess-unit-toggle" role="group" aria-label="W×D×L unit"><button type="button" class="assess-unit-btn is-selected" data-dimension-unit="cm" aria-label="Show dimensions in centimeters" aria-pressed="true">cm</button><button type="button" class="assess-unit-btn" data-dimension-unit="mm" aria-label="Show dimensions in millimeters" aria-pressed="false">mm</button><button type="button" class="assess-unit-btn" data-dimension-unit="in" aria-label="Show dimensions in inches" aria-pressed="false">in</button></span><span class="sr-only" data-dimension-status>Dimensions shown in centimeters</span></div><div class="assess-dims">';
    foreach(['width'=>'Width','depth'=>'Depth','length'=>'Length'] as $k=>$lab)$o.='<label>'.$lab.' <span class="muted tiny dimension-unit-label">cm</span><input name="assess_'.$k.'" value="'.h($a[$k]).'" inputmode="decimal" maxlength="80" placeholder="—" data-dimension-input data-cm="'.h($a[$k]).'"></label>';
    $o.='</div>';
    foreach(['periskin'=>'Periskin','drainage'=>'Drainage','smell'=>'Odor','dressing'=>'Dressing','treatment'=>'Treatment'] as $k=>$lab){
        $ph=['periskin'=>'e.g. intact, erythema','drainage'=>'e.g. none, scant serous','smell'=>'e.g. none, faint, foul','dressing'=>'e.g. gauze, foam','treatment'=>'e.g. saline, ointment'][$k];
        $o.='<label>'.$lab.'<input name="assess_'.$k.'" value="'.h($a[$k]).'" maxlength="80" placeholder="'.$ph.'"></label>';
    }
    return $o.'</fieldset>';
}
function wound_card(array $selected,array $w,string $date,string $csrf):string{
    $u=$w['updates'][$date]??null;$photos=$u['photos']??[];$hasPhotos=count($photos)>0;$dayNotes=wound_notes_for($w,$date);$noteCount=count($dayNotes);
    $classes='wound-card '.($hasPhotos?'has-photos':'missing').($noteCount?' noted':'');
    if($u&&$hasPhotos)$state='✓ '.photo_word(count($photos));
    elseif($u)$state='○ No photos added';
    else $state='○ Not updated on this date';
    $bodyId='wound-body-'.h($w['id']);
    $toggle='<button type="button" class="wound-collapse" aria-expanded="true" aria-controls="'.$bodyId.'" aria-label="Collapse '.h($w['name']).'"><span class="wound-collapse-icon" aria-hidden="true"></span><span class="sr-only wound-collapse-label">Collapse</span></button>';
    $o='<article class="'.$classes.'" data-patient-id="'.h(active_patient_id()).'" data-library-id="'.h($selected['id']).'" data-wound-id="'.h($w['id']).'"><div class="wound-title"><div class="wound-title-text"><p class="state">'.$state.'</p><h3>'.h($w['name']).'</h3><small>'.h($w['location']).'</small></div><div class="wound-title-actions">'.notes_trigger('notes-'.h($w['id']),$noteCount,'Wound notes').$toggle.'</div></div><div class="wound-body" id="'.$bodyId.'">';
    if($noteCount){
        $o.='<section class="wound-notes-panel" aria-label="Wound notes for this date">';
        foreach($dayNotes as $note)$o.='<p class="note-entry">'.note_mark_icon().'<span>'.h($note['text']??'').'</span></p>';
        $o.='</section>';
    }
    if(!$hasPhotos)$o.='<div class="wound-photo-meta">'.assessment_panel($u,$w['id'],$w['name']).'</div>';
    $actions='';
    $addPhoto='<button type="button" onclick="showModal(\'photo-add-'.h($w['id']).'-'.h($date).'\')">Add photo</button>';
    if($u){
        $o.=$hasPhotos?photo_gallery($photos,$w,$selected,$date,$csrf):'<div class="no-photo">No photos added</div>';
        if(account_can_add())$actions.=$addPhoto;
        if(account_can_edit())$actions.='<button type="button" class="ghost" onclick="showModal(\'update-'.h($w['id']).'\')">Edit update</button><form method="post" onsubmit="return confirm(\'Delete this date update and its photos?\')">'.hidden($csrf,$selected['id'],$w['id'],$date).'<input type="hidden" name="op" value="update_delete"><button class="danger ghost" type="submit">Delete update</button></form>';
    }else{
        if(account_can_edit())$actions.='<button type="button" onclick="showModal(\'update-'.h($w['id']).'\')">Add update for this date</button>';
        if(account_can_add())$actions.=$addPhoto;
    }
    if($actions!=='')$o.='<div class="row">'.$actions.'</div>';
    return $o.'</div></article>';
}
function day_view(array $selected,string $date,string $csrf):string{
    $notesCount=count($selected['day_notes'][$date]??[]);
    $active=array_values(array_filter($selected['wounds'],fn($w)=>!empty($w['active'])));
    $updated=0;$photoTotal=0;
    foreach($active as $w){if(isset($w['updates'][$date]))$updated++;$photoTotal+=count($w['updates'][$date]['photos']??[]);}
    $o='<div class="day-head"><div><p class="eyebrow">Selected day</p><h2>'.h(date('l, F j, Y',strtotime($date))).'</h2>'.day_count_line($selected,$date).'</div>'.notes_trigger('notes-day',$notesCount,'Day notes').'</div>';
    if(!$updated)$o.='<div class="empty compact"><strong>No wound updates recorded</strong><span>This date remains intentionally blank until an update is added.</span></div>';
    elseif($photoTotal===0)$o.='<div class="empty compact"><strong>No photos recorded on this date</strong><span>Note-only updates still appear below, grayed out.</span></div>';
    $o.='<div class="wound-grid">';
    foreach($active as $w)$o.=wound_card($selected,$w,$date,$csrf);
    return $o.'</div>';
}
function gallery_view(array $selected,string $date,string $csrf,string $order='desc'):string{
    $days=photo_days($selected,$order);
    $nextOrder=$order==='asc'?'desc':'asc';
    $orderLabel=$order==='asc'?'Oldest first. Show newest first.':'Newest first. Show oldest first.';
    $orderToggle='<a class="gallery-order-toggle" href="'.app_url($selected['id'],$date,'gallery',$nextOrder).'#photo-gallery-card" aria-label="'.h($orderLabel).'" title="'.h($orderLabel).'"><span aria-hidden="true">⇅</span><span class="sr-only">'.h($orderLabel).'</span></a>';
    $o='<div id="photo-gallery-card" class="day-head" tabindex="-1"><div><p class="eyebrow">Photo gallery</p><h2>Days and wounds with pictures</h2><p class="muted">Only dates and wounds that have photos are listed.</p></div>'.$orderToggle.'</div>';
    if(!$days)return $o.'<div class="empty"><h2>No photos recorded</h2><p>Add photos from the day record view and they will appear here.</p></div>';
    if(photo_count_on_date($selected,$date)===0)$o.='<div class="empty compact"><strong>'.h(date('l, F j',strtotime($date))).' has no photos</strong><span>Showing only days that do.</span></div>';
    $openKey=isset($days[$date])?$date:array_key_first($days);
    $o.='<div class="photo-accordion">';
    foreach($days as $ds=>$entries){
        $count=0;foreach($entries as $e)$count+=count($e['photos']);
        $counts=day_count_phrases($selected,$ds);
        $countLabel=photo_word($count).' · '.count($entries).' wound'.(count($entries)===1?'':'s').($counts?' · '.implode(' · ',$counts):'');
        $o.='<details class="day-acc"'.($ds===$openKey?' open':'').' id="gallery-day-'.$ds.'"><summary><span><strong>'.h(date('l, F j, Y',strtotime($ds))).'</strong><small>'.h($countLabel).'</small></span><span class="chev" aria-hidden="true"></span></summary><div class="day-panel">';
        foreach($entries as $e){
            $w=$e['wound'];$pc=count($e['photos']);
            $o.='<details class="wound-acc" open><summary><span><strong>'.h($w['name']).'</strong><small>'.h($w['location']).' · '.photo_word($pc).'</small></span><span class="chev" aria-hidden="true"></span></summary>';
            if($e['notes']){$o.='<section class="wound-notes-panel update-note" aria-label="Wound notes">';foreach($e['notes'] as $note)$o.='<p class="note-entry">'.note_mark_icon().'<span>'.h($note['text']??'').'</span></p>';$o.='</section>';}
            $o.=photo_gallery($e['photos'],$w,$selected,$ds,$csrf);
            $addPhoto=account_can_add()?'<button type="button" onclick="showModal(\'photo-add-'.h($w['id']).'-'.h($ds).'\')">Add photo</button>':'';
            $o.='<div class="row acc-actions">'.$addPhoto.'<a class="ghost button-link" href="'.app_url($selected['id'],$ds,'day').'">Open day record</a></div></details>';
        }
        $o.='</div></details>';
    }
    return $o.'</div>';
}
function app_config(): array {
    static $config = null;
    if ($config !== null) return $config;
    $raw = @file_get_contents(__DIR__ . '/app.config.json');
    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    $config = is_array($decoded) ? $decoded : [];
    return $config;
}
function note_filter_presets_html(): string {
    $filter = app_config()['note_filter'] ?? null;
    if (!is_array($filter)) return '';
    $label = trim((string)($filter['quick_label'] ?? 'Quick:'));
    if ($label === '') $label = 'Quick:';
    $presets = [];
    foreach ($filter['presets'] ?? [] as $preset) {
        if (!is_string($preset)) continue;
        $text = trim($preset);
        if ($text !== '') $presets[] = $text;
    }
    if (!$presets) return '';
    $html = '<div class="note-filter-presets" aria-label="Quick filters"><span>'.h($label).'</span>';
    foreach ($presets as $preset) {
        $name = rtrim($preset, " \t:");
        $html .= '<button type="button" class="note-filter-preset" data-note-filter-preset="'.h($preset).'" aria-label="Filter notes by '.h($name).'">'.h($preset).'</button>';
    }
    return $html.'</div>';
}
function is_postop_library(array $l):bool{return ($l['type']??'')==='Postoperative Wound';}
function days_since(string $start,string $date):?int{
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$start)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||$date<$start)return null;
    return (int)(new DateTimeImmutable($start))->diff(new DateTimeImmutable($date))->days;
}
function count_row_day(array $row,string $date):?int{
    $n=days_since((string)($row['start_date']??''),$date);
    if($n===null)return null;
    return $n+(((int)($row['start_day']??0))===1?1:0);
}
function default_count_rows(array $l):array{return [['id'=>new_id('row'),'label'=>'POD','start_date'=>(string)$l['start_date'],'start_day'=>0]];}
function library_count_rows(array $l):array{
    $rows=[];
    $source=is_array($l['count_rows']??null)?$l['count_rows']:[['id'=>'row-pod','label'=>'POD','start_date'=>(string)($l['start_date']??''),'start_day'=>0]];
    foreach($source as $row){
        if(!is_array($row))continue;
        $id=(string)($row['id']??'');
        $label=trim(preg_replace('/\s+/u',' ',(string)($row['label']??''))??'');
        $start=(string)($row['start_date']??'');
        if($id===''||$label===''||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$start))continue;
        $rows[]=['id'=>$id,'label'=>$label,'start_date'=>$start,'start_day'=>((int)($row['start_day']??0))===1?1:0];
    }
    usort($rows,fn($a,$b)=>[$a['start_date'],strtolower($a['label']),$a['id']]<=>[$b['start_date'],strtolower($b['label']),$b['id']]);
    return $rows;
}
function day_count_phrases(array $l,string $date):array{
    if(!is_postop_library($l))return [];
    $phrases=[];
    foreach(library_count_rows($l) as $row){
        $n=count_row_day($row,$date);
        if($n===null)continue;
        $phrase=$row['label'].' '.$n;
        if(!in_array($phrase,$phrases,true))$phrases[]=$phrase;
    }
    return $phrases;
}
function day_count_line(array $l,string $date):string{
    $phrases=day_count_phrases($l,$date);
    return $phrases?'<p class="day-counts">'.h(implode(' · ',$phrases)).'</p>':'';
}
function month_nav_date(DateTimeImmutable $cur,int $delta,DateTimeImmutable $start,DateTimeImmutable $end):?string{
    $day=(int)$cur->format('j');
    $base=$cur->modify('first day of this month')->modify(($delta>=0?'+':'').$delta.' month');
    $target=$base->setDate((int)$base->format('Y'),(int)$base->format('n'),min($day,(int)$base->format('t')));
    if($target<$start)$target=$start;
    if($target>$end)$target=$end;
    if($target->format('Y-m')!==$base->format('Y-m'))return null;
    return $target->format('Y-m-d');
}
function timeline_months(array $l,string $date,string $view,DateTimeImmutable $start,DateTimeImmutable $end):string{
    $selectedYear=(int)substr($date,0,4);
    $out='<div class="timeline-months" hidden>';
    for($year=(int)$start->format('Y');$year<=(int)$end->format('Y');$year++){
        $out.='<section data-timeline-year="'.$year.'"'.($year===$selectedYear?'':' hidden').'><div class="timeline-year-nav"><button type="button" data-year-step="-1" aria-label="Previous year"'.($year===(int)$start->format('Y')?' disabled':'').'>←</button><strong>'.$year.'</strong><button type="button" data-year-step="1" aria-label="Next year"'.($year===(int)$end->format('Y')?' disabled':'').'>→</button></div><div class="timeline-month-grid">';
        for($m=1;$m<=12;$m++){
            $month=sprintf('%04d-%02d',$year,$m);
            if($month<$start->format('Y-m')||$month>$end->format('Y-m'))continue;
            $first=maxdate($start,new DateTimeImmutable($month.'-01'));
            $last=mindate($end,new DateTimeImmutable($month.'-01 last day of this month'));
            $photos=0;$notes=0;$meter='';
            for($day=$first;$day<=$last;$day=$day->modify('+1 day')){
                $ds=$day->format('Y-m-d');$n=photo_count_on_date($l,$ds);$photos+=$n;$notes+=notes_count_on_date($l,$ds);
                $meter.='<i'.($n?' class="active"':'').'></i>';
            }
            // Keep the selected date when reopening its month; otherwise mirror the reference: today or first available day.
            $current=$month===substr($date,0,7);
            $target=$current?$date:($month===$end->format('Y-m')?$end->format('Y-m-d'):$first->format('Y-m-d'));
            $summary=photo_word($photos).' · '.$notes.' note'.($notes===1?'':'s');
            $out.='<a class="timeline-month'.($current?' current':'').'" href="'.app_url($l['id'],$target,$view).'"'.($current?' aria-current="date"':'').' aria-label="'.h($first->format('F Y').', '.$summary).'"><strong>'.$first->format('M').'</strong><div class="timeline-month-meter" aria-hidden="true">'.$meter.'</div><span>'.h($summary).'</span></a>';
        }
        $out.='</div></section>';
    }
    return $out.'</div>';
}
function timeline(array $l,string $date,string $view='day'):string{
    $filter=note_filter_query();$active=$filter!=='';
    $start=new DateTimeImmutable($l['start_date']);$end=new DateTimeImmutable('today');$cur=new DateTimeImmutable($date);$month=$cur->format('Y-m');
    $first=maxdate($start,new DateTimeImmutable($month.'-01'));$last=mindate($end,new DateTimeImmutable($month.'-01 last day of this month'));
    $postop=is_postop_library($l);$rows=$postop?library_count_rows($l):[];
    $prevMonth=month_nav_date($cur,-1,$start,$end);$nextMonth=month_nav_date($cur,1,$start,$end);
    $prevLink=$prevMonth!==null?'<a href="'.app_url($l['id'],$prevMonth,$view).'">Previous month</a>':'<span class="month-nav-disabled">Previous month</span>';
    $nextLink=$nextMonth!==null?'<a href="'.app_url($l['id'],$nextMonth,$view).'">Next month</a>':'<span class="month-nav-disabled">Next month</span>';
    $out='<nav class="timeline" aria-label="Date timeline"><div class="timeline-scale-heading"><strong data-timeline-title data-day-title="'.h($cur->format('F Y')).'">'.$cur->format('F Y').'</strong><div class="timeline-scale" role="group" aria-label="Timeline scale"><button type="button" data-timeline-zoom="months" aria-pressed="false">Months</button><button type="button" data-timeline-zoom="days" aria-pressed="true">Days</button></div></div>'.timeline_months($l,$date,$view,$start,$end).'<div class="timeline-days"><div class="month-nav"><a href="'.app_url($l['id'],$start->format('Y-m-d'),$view).'">First day</a>'.$prevLink.'<strong>'.$cur->format('F Y').'</strong>'.$nextLink.'<a href="'.app_url($l['id'],gmdate('Y-m-d'),$view).'">Today</a></div>';
    $days='';$hasNotes=false;
    for($x=$first;$x<=$last;$x=$x->modify('+1 day')){
        $ds=$x->format('Y-m-d');$photos=photo_count_on_date($l,$ds);$nn=notes_count_on_date($l,$ds);$noteText=note_search_text_on_date($l,$ds);if($noteText!=='')$hasNotes=true;
        $counts=$postop?day_count_phrases($l,$ds):[];
        $label=$x->format('D j').($counts?', '.implode(', ',$counts):'').($photos?', '.photo_word($photos):', no photos').($nn?', '.$nn.' note'.($nn===1?'':'s'):'');
        $current=$ds===$date;$matched=note_text_matches_filter($noteText,$filter);
        $badges=$nn?'<span class="date-chip-badges">'.date_count_badge('Notes',$nn,'note').'</span>':'';
        $chip='<a aria-label="'.h($label).'" data-note-text="'.h($noteText).'"'.($current?' aria-current="date"':'').' class="date-chip '.($photos?'has-photos':'idle').' '.($current?'current':'').'" href="'.app_url($l['id'],$ds,$view).'"><small>'.$x->format('D').'</small><b>'.$x->format('j').'</b>'.($photos?'<span class="photo-mark" aria-hidden="true">'.$photos.'</span>':'').$badges.'</a>';
        if($postop){
            $stack='';
            foreach($rows as $row){
                $n=count_row_day($row,$ds);
                if($n===null)$stack.='<span class="pod-num is-blank" aria-hidden="true"></span>';
                else $stack.='<span class="pod-num" aria-label="'.h($row['label'].' '.$n).'"><span aria-hidden="true">'.$n.'</span></span>';
            }
            $days.='<div class="pod-day" data-date="'.h($ds).'"'.($matched?'':' hidden').'>'.$chip.($rows?'<div class="pod-stack">'.$stack.'</div>':'').'</div>';
        }else{
            $days.=$matched?$chip:str_replace(' class="date-chip',' hidden class="date-chip',$chip);
        }
    }
    $showFilter=$hasNotes||$active;
    $filterBtn=$showFilter?'<span class="timeline-note-filter" data-note-filter><button type="button" id="note-filter-trigger" class="timeline-note-filter-trigger'.($active?' is-active':'').'" aria-label="'.($active?'Notes filter active: '.h($filter):'Filter notes').'" aria-controls="note-filter-popover" aria-expanded="false" aria-haspopup="dialog" aria-pressed="'.($active?'true':'false').'"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M4 5h16l-6.2 7.1V18l-3.6 1.8v-7.7L4 5zm3.3 2 4.7 5.4v4.2l.8-.4v-3.8L16.7 7H7.3z"/></svg><span class="sr-only">Filter notes</span></button></span>':'';
    if($postop){
        $labels='';
        foreach($rows as $row){
            if(account_can_edit())$labels.='<button type="button" class="pod-row-label" onclick="showModal(\'count-row-'.h($row['id']).'\')" title="'.h($row['label']).'" aria-label="Edit '.h($row['label']).'">'.h($row['label']).'</button>';
            else $labels.='<span class="pod-row-label is-static" title="'.h($row['label']).'">'.h($row['label']).'</span>';
        }
        $stackGap=$hasNotes&&$rows?' has-badge-gap':'';
        if($stackGap!=='')$days=str_replace('class="pod-stack"','class="pod-stack has-badge-gap"',$days);
        $out.='<div class="pod-board">'.($rows?'<div class="pod-labels">'.$labels.'</div>':'').'<div class="pod-scroll'.($hasNotes&&!$rows?' has-note-badges':'').'">'.$days.$filterBtn.'</div></div>';
        if(account_can_edit())$out.='<div class="pod-actions"><button type="button" class="ghost small" onclick="showModal(\'count-row-new\')">Add row</button></div>';
    }else{
        $out.='<div class="date-row">'.$days.$filterBtn.'</div>';
    }
    if($showFilter)$out.='<div id="note-filter-popover" class="timeline-note-filter-popover" role="dialog" aria-label="Filter notes" hidden><div class="note-filter-field"><label class="sr-only" for="note-filter-input">Filter notes</label><input type="search" id="note-filter-input" placeholder="Filter notes" autocomplete="off" value="'.h($filter).'"><button type="button" class="note-filter-help" onclick="showModal(\'note-filter-help\')" aria-label="How note filtering works">i</button></div>'.note_filter_presets_html().'<div class="note-filter-meta"><span id="note-filter-status" role="status" aria-live="polite"></span><button type="button" id="note-filter-clear" class="ghost small"'.($active?'':' hidden').'>Clear</button></div></div>';
    return $out.'</div></nav>';
}
function count_row_dialog(string $csrf,array $l,string $date,?array $row=null):string{
    $id=$row?'count-row-'.h($row['id']):'count-row-new';
    $title=$row?'Edit day count':'Add day count';
    $label=$row['label']??'';
    $start=$row['start_date']??$date;
    $startDay=((int)($row['start_day']??0))===1?1:0;
    $daySelect='<label>Starts with<select name="start_day">';
    foreach([0=>'Day 0',1=>'Day 1'] as $value=>$text)$daySelect.='<option value="'.$value.'"'.($startDay===$value?' selected':'').'>'.$text.'</option>';
    $daySelect.='</select></label>';
    $o=dialog_start($id,$title).'<form method="post">'.hidden($csrf,$l['id'],'',$date).'<input type="hidden" name="op" value="count_row_save">'.($row?'<input type="hidden" name="row_id" value="'.h($row['id']).'">':'').'<label>Label<input name="label" value="'.h($label).'" maxlength="80" required placeholder="POD, S/P Sutures Removed"></label><label><span class="label-with-action">Starts on<a href="#" class="use-start-day" onclick="event.preventDefault();var i=this.closest(\'label\').querySelector(\'input\');i.value=\''.h($l['start_date']).'\';i.dispatchEvent(new Event(\'change\',{bubbles:true}));i.focus()">Use starting day ('.h(date('M j, Y',strtotime($l['start_date']))).')</a></span><input type="date" name="start_date" required min="'.h($l['start_date']).'" max="'.gmdate('Y-m-d').'" value="'.h($start).'"></label>'.$daySelect.'<p class="muted tiny">Day 0 counts the start date as 0. Day 1 counts the start date as 1. Later days count up from there.</p><div class="row"><button type="submit">Save row</button></div></form>';
    if($row)$o.='<form method="post" class="count-row-remove" onsubmit="return confirm(\'Remove this day count row?\')">'.hidden($csrf,$l['id'],'',$date).'<input type="hidden" name="op" value="count_row_delete"><input type="hidden" name="row_id" value="'.h($row['id']).'"><button class="danger ghost" type="submit">Remove row</button></form>';
    return $o.'</dialog>';
}
function maxdate(DateTimeImmutable $a,DateTimeImmutable $b):DateTimeImmutable{return $a>$b?$a:$b;}function mindate(DateTimeImmutable $a,DateTimeImmutable $b):DateTimeImmutable{return $a<$b?$a:$b;}
function dialog_start(string $id,string $title):string{return '<dialog id="'.$id.'" aria-labelledby="'.$id.'-title"><button type="button" class="close" onclick="this.closest(\'dialog\').close()" aria-label="Close">×</button><h2 id="'.$id.'-title">'.h($title).'</h2>';}
function note_filter_help_modal():string{return '<dialog id="note-filter-help" class="note-filter-help-dialog" aria-labelledby="note-filter-help-title"><button type="button" class="close" onclick="this.closest(\'dialog\').close()" aria-label="Close">×</button><h2 id="note-filter-help-title">Filter notes</h2><p>Type a word or phrase to show timeline dates with day or wound notes that contain it.</p><p class="muted tiny">The filter stays when you select a date. Opening a progress library or patient record clears it. Clear the field to show every date again.</p></dialog>';}
function account_modal(array $account,string $csrf,string $returnTo):string{
    $name=h($account['display_name']);
    return '<button type="button" id="account-trigger" class="account-trigger" onclick="showModal(\'account-information\')" aria-label="Open account information for '.$name.'">Welcome '.$name.'</button>'
        .dialog_start('account-information','Account information')
        .'<form method="post"><input type="hidden" name="op" value="account_save"><input type="hidden" name="csrf" value="'.h($csrf).'"><input type="hidden" name="return_to" value="'.h($returnTo).'"><label>Your name<input name="display_name" value="'.$name.'" autocomplete="name" maxlength="80" required></label><p class="muted tiny">This name appears in the top-right account control.</p><fieldset><legend>Change password</legend><p class="muted tiny">Leave all password fields blank to keep your current password.</p><label>Current password<input name="current_password" type="password" autocomplete="current-password"></label><label>New password<input name="new_password" type="password" autocomplete="new-password" minlength="8"></label><label>Confirm new password<input name="confirm_password" type="password" autocomplete="new-password" minlength="8"></label></fieldset><button type="submit">Save account</button></form></dialog>';
}
function edit_mode_bar():string{return '<div id="edit-mode-bar" class="edit-mode-bar" hidden><span><strong>Photo editing</strong><small>Show labels and management tools</small></span></div>';}
function photo_lightbox():string{
    $assess=account_can_edit()
        ? '<button type="button" class="assess-panel lightbox-assess is-empty" aria-label="Wound assessment"></button>'
        : '<div class="assess-panel lightbox-assess is-empty" aria-label="Wound assessment"></div>';
    return '<dialog id="photo-lightbox" class="photo-lightbox" aria-labelledby="lightbox-title"><button type="button" class="close lightbox-close" aria-label="Close expanded photo">×</button><header class="lightbox-context"><p id="lightbox-date" class="eyebrow"></p><h2 id="lightbox-title">Photo viewer</h2><p id="lightbox-wound"></p><div class="lightbox-meta"><div class="photo-date-navigation lightbox-date-navigation" hidden><span>Dates with photos</span><div><button type="button" class="ghost small lightbox-date-prev">Previous date</button><button type="button" class="ghost small lightbox-date-next">Next date</button><div class="date-jump"><button type="button" class="ghost small date-jump-toggle" aria-expanded="false" aria-haspopup="menu" aria-label="More date options"><svg viewBox="0 0 12 12" width="12" height="12" aria-hidden="true"><path d="M2.5 4.5 6 8l3.5-3.5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></button><div class="date-jump-menu" role="menu" hidden><button type="button" role="menuitem" data-jump="first"><svg class="date-jump-icon" viewBox="0 0 12 12" width="12" height="12" aria-hidden="true"><path d="M3 2.5v7M9 2.5 5 6l4 3.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg><span>First</span><small></small></button><button type="button" role="menuitem" data-jump="last"><svg class="date-jump-icon" viewBox="0 0 12 12" width="12" height="12" aria-hidden="true"><path d="M9 2.5v7M3 2.5 7 6 3 9.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Last</span><small></small></button><p class="date-jump-span" aria-live="polite"></p></div></div></div></div>'.$assess.'</div></header><div class="lightbox-stage"><button type="button" class="ghost lightbox-prev">Previous shot</button><figure><img alt=""><figcaption><strong></strong><small></small></figcaption></figure><button type="button" class="ghost lightbox-next">Next shot</button></div><p class="lightbox-status" aria-live="polite"></p><p class="lightbox-keys" hidden><span><kbd>←</kbd> <kbd>→</kbd> shots</span><span aria-hidden="true">·</span><span><kbd>Shift</kbd> <kbd>←</kbd> previous date</span><span aria-hidden="true">·</span><span><kbd>Shift</kbd> <kbd>→</kbd> next date</span></p></dialog>';
}
function format_note_time(string $iso):string{
    try{$dt=new DateTimeImmutable($iso);return $dt->setTimezone(new DateTimeZone('UTC'))->format('M j, Y · H:i').' UTC';}
    catch(Throwable $e){return $iso;}
}
function note_icon(string $kind,string $label):string{
    $svgs=[
      'edit'=>'<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zm17.71-10.21a1 1 0 0 0 0-1.41l-2.34-2.34a1 1 0 0 0-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg>',
      'delete'=>'<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M6 19a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>',
    ];
    return '<span class="note-icon-wrap"><span class="note-tip" role="tooltip">'.$label.'</span><button type="'.($kind==='delete'?'submit':'button').'" class="note-icon note-'.$kind.'" aria-label="'.$label.'"'.($kind==='delete'?' name="op" value="note_delete" onclick="return confirm(\'Delete this note?\')"':'').'>'.$svgs[$kind].'</button></span>';
}
function note_modal(string $id,string $title,array $notes,string $csrf,array $l,string $scope,string $date='',string $wid=''):string{
    $canEdit=account_can_edit();
    $canAdd=account_can_add();
    $o=dialog_start($id,$title).'<div class="note-list">';
    if(!$notes)$o.='<p class="note-empty">No notes yet.</p>';
    foreach($notes as $n){
        $nid=h($n['id']);
        $when=format_note_time((string)$n['created_at']);
        $iso=h($n['created_at']);
        $fields=hidden($csrf,$l['id'],$wid,$date).'<input type="hidden" name="scope" value="'.$scope.'"><input type="hidden" name="note_id" value="'.$nid.'">';
        $o.='<article class="note-row" data-note-id="'.$nid.'">';
        $o.='<div class="note-read"><div class="note-body"><p class="note-text">'.h($n['text']).'</p><time datetime="'.$iso.'">'.$when.'</time></div>';
        if($canEdit){
            $o.='<div class="note-tools">'.note_icon('edit','Edit');
            $o.='<form method="post" class="note-delete-form">'.$fields.note_icon('delete','Delete').'</form></div>';
        }
        $o.='</div>';
        if($canEdit)$o.='<form method="post" class="note-edit-form"><input type="hidden" name="op" value="note_edit">'.$fields.'<label class="sr-only" for="note-text-'.$nid.'">Note text</label><textarea id="note-text-'.$nid.'" name="text" required>'.h($n['text']).'</textarea><div class="row"><button type="submit">Save note</button><button type="button" class="ghost note-cancel">Cancel</button></div></form>';
        $o.='</article>';
    }
    $o.='</div>';
    if($canAdd)$o.='<form method="post" class="note-add-form"><input type="hidden" name="op" value="note_add">'.hidden($csrf,$l['id'],$wid,$date).'<input type="hidden" name="scope" value="'.$scope.'"><label>New note<textarea name="text" required></textarea></label><button type="submit">Add note</button></form>';
    return $o.'</dialog>';
}
function photo_add_dialog(string $csrf,array $l,array $w,string $date):string{return dialog_start('photo-add-'.h($w['id']).'-'.h($date),'Add photo to '.$w['name'].' · '.date('M j, Y',strtotime($date))).'<form method="post" enctype="multipart/form-data">'.hidden($csrf,$l['id'],$w['id'],$date).'<label>Shot name / angle (optional)<input name="angle" placeholder="For example: Shot 3 or Side"></label><label>Description (optional)<input name="caption" placeholder="For example: Seeded reference images"></label><label>JPEG, PNG, or WebP (max 15 MB)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label><div class="row"><button type="submit" name="op" value="upload">Upload image</button><button class="ghost" type="submit" name="op" value="placeholder">Create placeholder photo</button></div></form></dialog>';}
function photo_edit_dialog(string $csrf,array $l,array $w,string $date,array $p):string{return dialog_start('photo-'.h($p['id']),'Edit shot').'<form method="post">'.hidden($csrf,$l['id'],$w['id'],$date).'<input type="hidden" name="photo_id" value="'.h($p['id']).'"><label>Shot name / angle (optional)<input name="angle" value="'.h($p['angle']).'" placeholder="For example: Shot 3 or Side"></label><label>Description (optional)<input name="caption" value="'.h($p['caption']).'" placeholder="For example: Seeded reference images"></label><div class="row"><button type="submit" name="op" value="photo_edit">Save shot</button><button class="danger ghost" type="submit" name="op" value="photo_delete" onclick="return confirm(\'Delete this photo?\')">Delete photo</button></div></form></dialog>';}
function modals(array $l,string $csrf,string $date):string{
    $canEdit=account_can_edit();
    $canAdd=account_can_add();
    $o='';
    if($canEdit){
        $o.=dialog_start('library-new','Add progress library').library_form($csrf).'</dialog>';
        $o.=dialog_start('library-edit','Edit progress library').library_form($csrf,$l).'</dialog>';
        $o.=dialog_start('wound-new','Add wound').wound_form($csrf,$l).'</dialog>';
    }
    $o.=note_modal('notes-library','Library notes',$l['notes'],$csrf,$l,'library');
    $o.=note_modal('notes-day','Day notes',$l['day_notes'][$date]??[],$csrf,$l,'day',$date);
    foreach($l['wounds'] as $w){
        if($canEdit)$o.=dialog_start('wound-'.h($w['id']),'Edit '.$w['name']).wound_form($csrf,$l,$w).'</dialog>';
        $o.=note_modal('notes-'.$w['id'],$w['name'].' notes · '.date('M j, Y',strtotime($date)),wound_notes_for($w,$date),$csrf,$l,'wound',$date,$w['id']);
        $addDates=[];
        if(!empty($w['active']))$addDates[$date]=true;
        if($canEdit&&!empty($w['active'])){
            $u=$w['updates'][$date]??null;
            $o.=dialog_start('update-'.h($w['id']),($u?'Edit':'Add').' update for '.$w['name']).'<form method="post">'.hidden($csrf,$l['id'],$w['id'],$date).'<input type="hidden" name="op" value="update_save">'.assessment_form($u).'<label>Wound note<textarea name="note">'.h(update_note_for($w,$date)).'</textarea></label><button type="submit">Save update</button></form></dialog>';
        }
        foreach(($w['updates']??[]) as $ds=>$upd){
            if($canEdit)foreach(($upd['photos']??[]) as $p)$o.=photo_edit_dialog($csrf,$l,$w,$ds,$p);
            if(!empty($upd['photos']))$addDates[$ds]=true;
        }
        if($canAdd)foreach($addDates as $ds=>$_)$o.=photo_add_dialog($csrf,$l,$w,$ds);
    }
    if($canEdit&&is_postop_library($l)){
        $o.=count_row_dialog($csrf,$l,$date);
        foreach(library_count_rows($l) as $row)$o.=count_row_dialog($csrf,$l,$date,$row);
    }
    return $o;
}
function library_form(string $csrf,?array $l=null):string{return '<form method="post"><input type="hidden" name="op" value="library_save"><input type="hidden" name="csrf" value="'.h($csrf).'"><input type="hidden" name="library_id" value="'.h($l['id']??'').'"><label>Name<input name="name" value="'.h($l['name']??'').'" required></label><label>Type<select name="type" required>'.implode('',array_map(fn($x)=>'<option '.(($l['type']??'')===$x?'selected':'').'>'.$x.'</option>',['Pressure Injury','Mole Monitoring','Postoperative Wound','Custom'])).'</select></label><label>Custom type (required when Custom)<input name="custom_type" value="'.h($l['custom_type']??'').'"></label><label>Starting date<input type="date" name="start_date" max="'.gmdate('Y-m-d').'" value="'.h($l['start_date']??gmdate('Y-m-d')).'" required></label><label>Description<textarea name="description">'.h($l['description']??'').'</textarea></label><button type="submit">Save library</button></form>';}
function wound_form(string $csrf,array $l,?array $w=null):string{return '<form method="post">'.hidden($csrf,$l['id']).'<input type="hidden" name="op" value="wound_save"><input type="hidden" name="wound_id" value="'.h($w['id']??'').'"><label>Name<input name="name" value="'.h($w['name']??'').'" required></label><label>Location / description<input name="location" value="'.h($w['location']??'').'"></label><label class="check"><input type="checkbox" name="active" '.(($w['active']??true)?'checked':'').'> Active (inactive history remains retained)</label><button type="submit">Save wound</button></form>';}
function css():string{return <<<'CSS'
:root{--ink:#163238;--muted:#4d6166;--brand:#0f5c69;--brand2:#164e63;--soft:#eef5f3;--line:#d7e3e0;--control:#5e7370;--focus:#0f5c69;--danger:#a12a38;--paper:#fff;--shadow:0 12px 30px rgba(22,50,56,.08)}*{box-sizing:border-box}html{background:#f4f7f6;color:var(--ink);font:15px/1.5 ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;scroll-padding-top:80px}body{margin:0;min-height:100vh}.skip-link{position:absolute;left:12px;top:-48px;z-index:100;background:#fff;color:var(--ink);padding:.55rem .9rem;border-radius:8px;font-weight:800;box-shadow:var(--shadow)}.skip-link:focus,.skip-link:focus-visible{top:12px}a{color:var(--brand);text-decoration:none}button,input,select,textarea{font:inherit}button{border:0;border-radius:9px;background:var(--brand);color:white;font-weight:750;padding:.68rem 1rem;cursor:pointer;min-height:32px}button:hover{filter:brightness(.94)}button:disabled{opacity:.35;cursor:not-allowed}button:focus-visible,a:focus-visible,input:focus-visible,textarea:focus-visible,select:focus-visible{outline:3px solid var(--focus);outline-offset:2px}.ghost{background:white;color:var(--brand);border:1px solid var(--line)}.danger{color:var(--danger)}.small{padding:.38rem .65rem;font-size:.83rem}.topbar{height:68px;padding:0 max(24px,calc((100vw - 1500px)/2));display:flex;align-items:center;justify-content:space-between;background:#fff;border-bottom:1px solid var(--line);position:sticky;top:0;z-index:10}.wordmark{display:flex;gap:11px;align-items:center;color:var(--ink);font-size:1.05rem;font-weight:800}.wordmark span,.brandmark{display:grid;place-items:center;background:var(--brand2);color:#fff;font-size:1.5rem;border-radius:10px;width:36px;height:36px}.top-actions,.row{display:flex;gap:.5rem;align-items:center;flex-wrap:wrap}.top-actions form,.row form,.head-buttons form,.photo-actions form{margin:0}.status{border-radius:99px;background:#e7f6ed;color:#17633a;padding:.35rem .7rem;font-size:.8rem;font-weight:750}.status.offline{background:#fff2dc;color:#8b4a0c}.app{max-width:1500px;margin:auto;padding:28px}.pagehead{display:flex;justify-content:space-between;margin:20px 0 26px}.pagehead h1,.library-head h1{font-size:2rem;margin:.15rem 0}.eyebrow{margin:0;color:var(--brand);font-size:.72rem;font-weight:850;letter-spacing:.11em;text-transform:uppercase}.muted{color:var(--muted)}.tiny{font-size:.78rem}.patient-card{max-width:720px;background:#fff;border:1px solid var(--line);box-shadow:var(--shadow);border-radius:16px;padding:20px 22px;display:grid;gap:14px;color:var(--ink)}.patient-open{display:flex;gap:16px;align-items:center;color:var(--ink)}.patient-name{display:flex;flex-direction:column;flex:1;min-width:0}.patient-name strong{font-size:1.2rem}.patient-go{justify-self:start;font-weight:800}.patient-meta{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 18px;margin:0;padding:14px 0 4px;border-top:1px solid var(--line)}.patient-meta>div{min-width:0}.patient-meta dt{margin:0;color:var(--muted);font-size:.72rem;font-weight:850;letter-spacing:.08em;text-transform:uppercase}.patient-meta dd{margin:.2rem 0 0;font-weight:750;font-size:1.05rem;color:var(--ink)}.patient-facts{display:flex;flex-wrap:wrap;gap:8px 18px;align-items:center;margin:-8px 0 18px;padding:12px 14px;background:#fff;border:1px solid var(--line);border-radius:12px;color:var(--ink)}.patient-facts>span{display:flex;align-items:baseline;gap:.45rem;flex-wrap:wrap}.patient-facts strong{color:var(--muted);font-size:.72rem;letter-spacing:.08em;text-transform:uppercase}.weight-control{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.weight-value{font-weight:800;font-variant-numeric:tabular-nums}.unit-toggle{display:inline-flex;border:1px solid var(--line);border-radius:999px;overflow:hidden;background:#eef4f2}.unit-btn{min-height:32px;padding:.28rem .7rem;border:0;border-radius:0;background:transparent;color:var(--muted);font-size:.8rem;font-weight:800;box-shadow:none}.unit-btn:hover{filter:none;background:#e0ece8}.unit-btn[aria-pressed="true"]{background:var(--brand);color:#fff}.unit-btn[aria-pressed="true"]:hover{filter:brightness(.94);background:var(--brand)}.library-item small,.manage-list small,.patient-name small{display:block;color:var(--muted);margin-top:3px;overflow-wrap:anywhere}.avatar{width:88px;height:110px;display:block;border-radius:12px;background:#07090b;overflow:hidden;flex:none}.avatar img{display:block;width:100%;height:100%;object-fit:cover}.compact-avatar{width:44px;height:54px;border-radius:9px}.avatar-empty{display:grid;place-items:center;background:#e4eeeb;color:#8aa09c}.avatar-empty svg{width:58%;height:58%}.patient-facts{align-items:center}.crumb{display:flex;gap:9px;margin:0 0 22px}.layout{display:grid;grid-template-columns:290px minmax(0,1fr);gap:28px}.sidebar{align-self:start;position:sticky;top:136px}.side-title{display:flex;justify-content:space-between;align-items:start;margin-bottom:14px}.side-title h2{margin:.25rem 0}.iconbtn{border-radius:50%;font-size:1.4rem;padding:0;width:38px;height:38px}.library-list{display:flex;flex-direction:column;gap:8px}.library-item{display:flex;justify-content:space-between;gap:6px;color:var(--ink);padding:13px;border:1px solid transparent;border-radius:11px}.library-item:hover{background:#fff}.library-item.selected{background:#fff;border-color:#b5d1cb;box-shadow:0 5px 18px rgba(22,50,56,.06)}.library-item em{align-self:start;background:#dff2ec;color:#17644f;border-radius:99px;font-size:.66rem;font-style:normal;padding:3px 6px}.sync-card{width:100%;text-align:left;margin-top:18px;padding:14px;background:#e5f0f4;color:var(--brand2);border:1px solid #bad1da}.sync-card span{display:block;font-weight:400;font-size:.78rem;margin-top:4px}.content{min-width:0}.library-head{background:#fff;border:1px solid var(--line);border-radius:16px;padding:22px;display:flex;justify-content:space-between;gap:20px;box-shadow:var(--shadow)}.noted{border-left:5px solid #bb7c20}.library-head p{color:var(--muted);margin:.4rem 0}.type{display:inline-block;background:#e6f1ef;color:#225f55;border-radius:99px;padding:4px 9px;font-size:.7rem;font-weight:800;text-transform:uppercase}.head-buttons{display:flex;gap:7px;align-items:start}.timeline{margin:22px 0;background:#fff;border:1px solid var(--line);border-radius:14px;overflow:hidden}.month-nav{padding:12px 15px;border-bottom:1px solid var(--line);display:grid;grid-template-columns:auto auto 1fr auto auto;gap:18px;align-items:center}.month-nav strong{text-align:center}.date-row{display:flex;align-items:flex-start;overflow-x:auto;gap:7px;row-gap:42px;padding:13px;scrollbar-width:thin}.date-chip{min-width:52px;min-height:48px;align-self:flex-start;text-align:center;border:1px solid var(--line);border-radius:9px;padding:7px 5px;color:var(--muted);background:#f3f5f4}.date-chip small,.date-chip b{display:block}.date-chip b{font-size:1.05rem}.date-chip.idle{background:#ecefed;color:#7a8b8e;border-color:#d5dddb}.date-chip.has-photos{background:#d8efe8;color:#0f4f44;border-color:#8fc4b8}.date-chip.current{outline:3px solid var(--brand);outline-offset:1px}.date-chip .photo-mark{position:absolute;top:3px;right:3px;min-width:1.15rem;height:1.15rem;padding:0 4px;border-radius:999px;background:#0f5c69;color:#fff;font-size:.58rem;font-weight:800;line-height:1.15rem}.date-chip em{font-size:.6rem;font-style:normal;font-weight:800;display:block}.day-head,.section-title{display:flex;align-items:center;justify-content:space-between;margin:25px 0 12px}.day-head h2,.section-title h2{margin:.15rem 0}.empty{display:grid;place-items:center;text-align:center;min-height:250px;background:#fff;border:1px dashed #aec3bf;border-radius:14px}.empty.compact{min-height:0;display:flex;gap:8px;align-items:center;justify-content:start;padding:14px 17px;margin-bottom:12px;color:var(--muted)}.wound-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:15px}.wound-card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:18px;min-width:0}.wound-card.missing{background:#e6eaea;color:#5a6b6e;border-style:dashed;border-color:#c5d0ce}.wound-card.has-photos{grid-column:1/-1;border-color:#9ec9be}.wound-grid:has(.has-photos) .wound-card.missing{grid-column:1/-1}.wound-title{display:flex;justify-content:space-between;align-items:start;gap:12px}.wound-title-text{min-width:0;flex:1}.wound-title-actions{display:flex;align-items:center;gap:8px;flex:none}.wound-collapse{display:grid;place-items:center;width:40px;height:40px;min-height:40px;padding:0;border:1px solid var(--line);border-radius:9px;background:#edf5f2;color:var(--brand);box-shadow:none}.wound-collapse:hover{filter:none;background:#e0ece8}.wound-collapse-icon{display:block;font-size:1.35rem;line-height:1;font-weight:800}.wound-collapse-icon::before{content:"⌄"}.wound-card.is-collapsed .wound-collapse-icon::before{content:"›"}.wound-card.is-collapsed .wound-body{display:none}.wound-card.is-collapsed .wound-title{padding-bottom:0;border-bottom:0}.wound-title h3{margin:.15rem 0}.state{font-size:.72rem;text-transform:uppercase;font-weight:850;letter-spacing:.06em;color:#20705e;margin:0}.missing .state{color:#59696c}.no-photo{background:#f3f5f4;border:1px dashed #b8c5c3;border-radius:9px;padding:22px;text-align:center;color:var(--muted);margin:12px 0}.angle-set{margin:14px 0}.angle-toolbar{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin:10px 0 0}.angle-status{margin:0;font-weight:800;color:#1a4f4a}.angle-stage{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:10px;align-items:center}.angle-frames{min-width:0}.angle-frames figure{margin:0;border:1px solid var(--line);border-radius:12px;overflow:hidden;background:#fff}.angle-set[data-mode="column"] .angle-frames{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:12px}.angle-set[data-mode="column"] .angle-stage{grid-template-columns:minmax(0,1fr)}.angle-frames img{display:block;width:100%;height:min(38vh,320px);object-fit:contain;background:#080a0c;cursor:zoom-in}.angle-set[data-mode="column"] .angle-frames img{height:160px}.angle-frames figcaption{padding:10px 12px;display:flex;align-items:flex-start;justify-content:space-between;gap:8px}.angle-frames figcaption span{min-width:0}.angle-frames figcaption small{display:block;color:var(--muted)}.photo-expand{display:inline-flex;align-items:center;gap:5px;flex:none}.photo-expand svg{width:15px;height:15px;display:block;flex:none}.angle-nav{min-width:44px;min-height:44px;padding:.55rem .7rem}.angle-dots{display:flex;flex-wrap:wrap;gap:6px;justify-content:center;margin-top:10px}.angle-dots[hidden]{display:none}.angle-dots button{background:#eef3f2;color:#35555a;border:1px solid var(--line);font-weight:750;padding:.4rem .7rem;min-height:36px}.angle-dots button[aria-selected="true"]{background:var(--brand);color:#fff;border-color:var(--brand)}.photo-manage{margin:8px 0 4px;border:1px solid var(--line);border-radius:10px;background:#f8fbfa}.photo-manage summary{cursor:pointer;padding:10px 12px;font-weight:750;color:var(--muted)}.photo-manage summary:focus-visible{outline:3px solid var(--focus);outline-offset:2px}.photo-manage ul{list-style:none;margin:0;padding:0 12px 12px}.photo-manage li{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;padding:8px 0;border-top:1px solid var(--line)}.photo-manage small{display:block;font-weight:500}.photo-actions{display:flex;justify-content:space-between;flex-wrap:wrap;gap:6px}.photo-actions button{padding:.45rem .55rem;font-size:.78rem;min-width:32px;min-height:32px}.manage-list{background:#fff;border:1px solid var(--line);border-radius:13px}.manage-list>div{padding:13px 15px;display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid var(--line)}.manage-list>div:last-child{border-bottom:0}.toast,.alert{padding:12px 16px;border-radius:9px}.toast{position:fixed;right:25px;top:80px;background:#173f43;color:#fff;z-index:20;box-shadow:var(--shadow)}.alert{background:#fff0f1;color:#8a2430;border:1px solid #e8bbc0;margin:13px 0}.login{min-height:calc(100vh - 56px);display:grid;place-items:center;padding:24px;background:radial-gradient(circle at 20% 10%,#dcedea 0,transparent 35%),radial-gradient(circle at 90% 70%,#dfecef 0,transparent 33%)}.login-card{width:min(440px,100%);padding:36px;background:#fff;border:1px solid var(--line);border-radius:20px;box-shadow:0 24px 70px rgba(25,61,65,.13)}.login-card h1{margin:.4rem 0;font-size:2rem}.login-card form,dialog form{display:grid;gap:13px}.demo{display:flex;flex-direction:column;align-items:stretch;gap:4px;width:100%;text-align:left;background:#eff5f4;color:var(--ink);font-weight:400;padding:12px;border-radius:9px;margin-top:18px;min-height:0}.demo strong{display:block;padding:2px 6px 2px}.demo-row{display:flex;flex-direction:column;align-items:flex-start;gap:1px;width:100%;background:transparent;color:inherit;font-weight:400;text-align:left;padding:7px 8px;border-radius:7px;min-height:0}.demo-row:hover{filter:none;background:#e4eeec}.demo-cred{white-space:nowrap}.demo-row code{font:inherit}.demo-row small{display:block;color:var(--muted);font-size:.8rem;font-weight:500;padding:0}.brandmark{margin-bottom:18px}label{display:grid;gap:5px;font-weight:700;color:#29484e}.label-with-action{display:flex;align-items:baseline;justify-content:space-between;gap:10px;flex-wrap:wrap}.use-start-day{font-size:.8rem;font-weight:700;text-decoration:underline;text-underline-offset:2px}input,select,textarea{width:100%;border:1px solid var(--control);border-radius:8px;padding:.68rem;background:#fff;color:var(--ink)}textarea{min-height:82px;resize:vertical}.check{display:flex;align-items:center}.check input{width:auto}dialog{width:min(570px,calc(100% - 28px));max-height:88vh;overflow:auto;border:1px solid var(--line);border-radius:16px;padding:27px;color:var(--ink);box-shadow:0 30px 90px rgba(0,0,0,.25)}dialog::backdrop{background:rgba(10,29,31,.55)}dialog h2{margin-top:0}.close{float:right;background:transparent;color:var(--muted);font-size:1.4rem;padding:.2rem}.photo-lightbox{width:100vw;max-width:100vw;height:100vh;max-height:100vh;margin:0;border:0;border-radius:0;padding:16px 20px 20px;background:#11181a;color:#e8f0ee;box-shadow:none;overflow:hidden;flex-direction:column}.photo-lightbox[open]{display:flex}.photo-lightbox::backdrop{background:#0a1012}.photo-lightbox h2{margin:4px 48px 10px 0;font-size:1.15rem;color:#e8f0ee}.photo-lightbox .close{float:none;position:absolute;top:12px;right:16px;z-index:2;color:#c5d4d1}.lightbox-stage{display:flex;align-items:stretch;gap:12px;flex:1;min-height:0;position:relative}.photo-lightbox figure{margin:0;flex:1;min-width:0;min-height:0;height:auto;display:grid;grid-template-rows:minmax(0,1fr) auto}.photo-lightbox img{width:100%;height:100%;max-width:100%;max-height:100%;min-width:0;min-height:0;object-fit:contain;object-position:center;background:transparent;border-radius:10px}.photo-lightbox figcaption{width:100%;padding:10px 4px 0;display:flex;flex-direction:column;gap:2px;text-align:center;align-items:center}.photo-lightbox figcaption small{color:#9eb0ad}.lightbox-status{flex:none;margin:8px 0 0;font-weight:750;color:#b7c9c5;text-align:center}.lightbox-prev,.lightbox-next{position:absolute;top:42%;z-index:1;flex:none;min-width:44px;min-height:44px;background:#1c2a2c;color:#e8f0ee;border-color:#314244}.lightbox-prev{left:0}.lightbox-next{right:0}.note-list{display:flex;flex-direction:column;gap:0;margin-bottom:18px;border:1px solid var(--line);border-radius:12px;overflow:visible}.note-empty{margin:0;padding:14px 12px;color:var(--muted);text-align:center}.note-row{padding:8px 10px;border-bottom:1px solid var(--line);background:#fff}.note-row:last-child{border-bottom:0}.note-read{display:flex;align-items:flex-start;gap:8px}.note-body{flex:1;min-width:0}.note-text{margin:0;font-weight:600;line-height:1.35}.note-body time{display:block;margin-top:2px;color:var(--muted);font-size:.75rem}.note-tools{display:flex;align-items:center;gap:2px;flex:none}.note-delete-form,.dialog .note-delete-form{display:flex;margin:0;padding:0;gap:0}.note-icon-wrap{display:inline-flex;align-items:center;gap:4px}.note-icon{width:36px;height:36px;min-height:36px;padding:0;display:grid;place-items:center;background:transparent;color:var(--brand);border-radius:8px;box-shadow:none}.note-icon:hover{filter:none;background:#eef5f3}.note-icon.note-delete{color:var(--danger)}.note-icon.note-delete:hover{background:#fdecee}.note-icon svg{width:18px;height:18px;display:block}.note-tip{display:none;background:#173f43;color:#fff;font-size:.72rem;font-weight:800;line-height:1;padding:5px 8px;border-radius:6px;white-space:nowrap}.note-icon-wrap.is-open .note-tip{display:inline-block}.note-icon-wrap.is-open .note-tip:has(+ .note-delete){background:#a12a38}.note-edit-form{display:none;gap:8px;margin-top:8px}.note-row.is-editing .note-edit-form{display:grid}.note-row.is-editing .note-read{display:none}.note-edit-form textarea{min-height:72px}.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}footer{text-align:center;color:var(--muted);font-size:.75rem;padding:20px}
.note-badge{display:inline-flex;align-items:center;gap:.12rem;border:1px solid #bcded4;border-radius:999px;background:#e5f5ef;color:#17644f;font-size:.56rem;font-style:normal;font-weight:800;line-height:1;padding:0 2px 0 5px;white-space:nowrap}.note-badge b{display:grid;place-items:center;min-width:1.35rem;height:1.35rem;border-radius:50%;background:#fff;color:#17644f;font-size:.56rem;line-height:1;transform:scale(.75);}.library-note-badge{align-self:center;flex:none}.notes-btn{display:inline-flex;align-items:center;gap:8px;flex:none;min-height:40px;padding:.48rem .72rem .48rem .95rem;border-radius:999px;font-weight:850;letter-spacing:.04em;line-height:1;box-shadow:0 6px 16px rgba(22,50,56,.08)}.notes-btn span{white-space:nowrap}.notes-btn.has-notes{background:#7a4314;color:#fff6e8;border:2px solid #7a4314}.notes-btn.has-notes:hover{filter:brightness(1.06)}.notes-btn.has-notes b{display:grid;place-items:center;min-width:1.55rem;height:1.55rem;border-radius:50%;background:#fff6e8;color:#7a4314;font-size:.82rem;line-height:1}.notes-btn.no-notes{background:#f4ead6;color:#5c3a0e;border:2px solid #b07a2c;padding-right:.95rem}.notes-btn.no-notes:hover{filter:brightness(.97);background:#efe1c4}.wound-card.missing .notes-btn{opacity:1}.wound-title small{display:block;color:var(--muted);margin-top:3px}.wound-notes-panel{margin:10px 0 12px;padding:12px 14px;background:#fff6e8;border:1px solid #d7b07a;border-left:5px solid #7a4314;border-radius:12px}.wound-notes-panel p{margin:0;font-weight:650;line-height:1.45;color:var(--ink)}.wound-notes-panel p+p{margin-top:8px}.day-notes-panel{margin:0 0 16px;padding:14px 16px;background:#fff6e8;border:1px solid #d7b07a;border-left:5px solid #7a4314;border-radius:12px}.day-notes-panel .eyebrow{margin:0 0 8px}.day-notes-panel p{margin:0;font-weight:650;line-height:1.45;color:var(--ink)}.day-notes-panel p+p{margin-top:10px}.photo-note{margin:10px 12px 12px;padding:10px 12px;background:#fff6e8;border-left:4px solid #7a4314;border-radius:8px;font-weight:650;color:var(--ink);font-size:.95rem;line-height:1.4}.date-row{padding-bottom:48px}.date-chip{position:relative}.date-chip small,.date-chip>b{display:block}.date-chip>b{font-size:1.05rem}.date-chip-badges{position:absolute;z-index:1;left:50%;top:calc(100% + 5px);transform:translateX(-50%);display:flex;flex-direction:column;align-items:center;gap:4px}.date-chip-badges .note-badge{box-shadow:0 1px 2px rgba(22,50,56,.12)}
.date-row{padding-bottom:54px}.date-chip-badges{top:calc(100% + 6px)}.date-chip-badges .note-badge{min-height:28px;gap:5px;padding:3px 5px 3px 8px;border-color:#8fc4b8;background:#d8efe8;color:#0f4f44;font-size:.75rem;box-shadow:0 2px 4px rgba(22,50,56,.14)}.date-chip-badges .note-badge-icon{width:15px;height:15px;display:block;flex:none}.date-chip-badges .note-badge b{min-width:20px;height:20px;background:#fff;color:#0f4f44;font-size:.75rem;transform:none}
.timeline{position:relative;overflow:visible}.timeline-note-filter{position:sticky;right:0;z-index:2;display:flex;align-self:flex-start;padding-left:5px;background:linear-gradient(90deg,transparent,#fff 28%)}.timeline-note-filter-trigger{display:grid;place-items:center;flex:none;width:38px;height:38px;min-height:38px;padding:0;border:1px solid var(--line);border-radius:50%;background:#fff;color:var(--brand);box-shadow:0 4px 10px rgba(22,50,56,.1)}.timeline-note-filter-trigger:hover{background:#edf5f2;color:var(--brand)}.timeline-note-filter-trigger.is-active{background:var(--brand);border-color:var(--brand);color:#fff;box-shadow:0 5px 12px rgba(15,92,105,.25)}.timeline-note-filter-trigger svg{width:18px;height:18px;display:block}.timeline-note-filter-popover{position:absolute;z-index:8;top:calc(100% + 8px);right:14px;width:min(380px,calc(100vw - 36px));padding:10px;background:#fff;border:1px solid #a9c8c1;border-radius:12px;box-shadow:0 14px 30px rgba(22,50,56,.16)}.timeline-note-filter-popover[hidden]{display:none}.note-filter-field{display:grid;grid-template-columns:minmax(0,1fr) 34px;gap:7px;align-items:center}.note-filter-field input{min-width:0;height:36px;padding:.45rem .65rem}.note-filter-help{display:grid;place-items:center;width:34px;height:34px;min-height:34px;padding:0;border:1px solid #b7d0cb;border-radius:50%;background:#eef5f3;color:#15574f;font-family:Georgia,serif;font-size:.95rem;font-weight:800}.note-filter-help:hover{background:#e0eeea;color:#15574f}.note-filter-presets{display:flex;flex-wrap:wrap;align-items:baseline;column-gap:9px;row-gap:4px;margin-top:8px;color:var(--muted);font-size:.72rem;font-weight:750}.note-filter-preset{min-height:0;padding:0;border:0;border-radius:0;background:transparent;color:var(--brand);font-size:.72rem;font-weight:850;letter-spacing:.02em;text-decoration:underline;text-decoration-thickness:1px;text-underline-offset:3px}.note-filter-preset:hover{background:transparent;color:#0a454f;filter:none}.note-filter-meta{display:flex;align-items:center;justify-content:space-between;gap:10px;min-height:28px;margin-top:7px;color:var(--muted);font-size:.76rem;font-weight:750}.note-filter-meta .small{min-height:28px;padding:.24rem .5rem}.note-filter-help-dialog{width:min(380px,calc(100% - 28px));padding:20px 22px}.note-filter-help-dialog h2{font-size:1.2rem}.note-filter-help-dialog p{margin:.55rem 0 0}
.view-switch{display:flex;gap:4px;width:fit-content;max-width:100%;margin:18px 0 0;padding:4px;background:#fff;border:1px solid var(--line);border-radius:12px}.view-switch a{padding:.5rem .95rem;border-radius:8px;color:var(--muted);font-weight:750}.view-switch a:hover{color:var(--ink)}.view-switch a[aria-current="page"]{background:var(--brand);color:#fff}.view-switch a[aria-current="page"]:hover{color:#fff}.button-link{display:inline-flex;align-items:center;justify-content:center;border:1px solid var(--line);border-radius:9px;background:#fff;color:var(--brand);font-weight:750;padding:.68rem 1rem;min-height:32px}.photo-accordion{display:grid;gap:10px}.photo-accordion details{background:#fff;border:1px solid var(--line);border-radius:14px}.photo-accordion summary{cursor:pointer;list-style:none;display:flex;justify-content:space-between;align-items:center;gap:12px;padding:16px 18px;scroll-margin-top:140px}.photo-accordion summary:focus-visible{outline:3px solid var(--focus);outline-offset:2px}.photo-accordion summary::-webkit-details-marker{display:none}.photo-accordion summary small{display:block;font-weight:600;color:var(--muted);margin-top:2px}.photo-accordion .chev{flex:none;color:var(--brand);font-size:.85rem;line-height:1;width:auto;height:auto;border:0;transform:none}.photo-accordion .chev::before{content:'▸'}.photo-accordion details[open]>summary .chev{transform:none}.photo-accordion details[open]>summary .chev::before{content:'▾'}.photo-accordion .day-panel{padding:0 14px 16px}.wound-acc{border:1px solid var(--line);border-radius:10px;margin-top:10px;background:#f8fbfa}.wound-acc summary{padding:12px 14px}.wound-acc .update-note{margin:0 14px 8px}.wound-acc .angle-set{margin:8px 14px 12px}.acc-actions{margin:0 14px 14px}
@media(max-width:980px){.app{padding:20px}.layout{grid-template-columns:240px minmax(0,1fr);gap:18px}.wound-grid{grid-template-columns:1fr}.library-head{display:block}.head-buttons{margin-top:16px;flex-wrap:wrap}.sidebar{top:136px}}@media(max-width:700px){.topbar{height:auto;min-height:68px;padding:10px 14px;flex-wrap:wrap;gap:8px}.wordmark{font-size:.9rem;max-width:calc(100% - 8px)}.status{font-size:.72rem;padding:.3rem .55rem}.app{padding:14px}.layout{display:block}.sidebar{position:static}.library-list{flex-direction:row;overflow-x:auto}.library-item{min-width:230px}.sync-card{margin-bottom:17px}.library-head{padding:17px}.month-nav{grid-template-columns:1fr 1fr}.month-nav strong{order:-1;grid-column:1/-1}.day-head{align-items:end;flex-wrap:wrap;gap:8px}.wound-card{padding:14px}.manage-list>div{align-items:start;flex-wrap:wrap;gap:8px}.toast{left:14px;right:14px}.top-actions{width:100%;justify-content:flex-end}.login-card{padding:25px}.patient-meta{grid-template-columns:1fr}.view-switch{width:100%;position:static;top:auto}.angle-stage{grid-template-columns:1fr 1fr}.angle-frames{grid-column:1/-1;order:-1}.angle-nav{width:100%}.angle-frames img{height:min(40vh,280px)}.photo-lightbox{padding:12px}}@media(min-width:701px) and (max-width:1180px){.app{padding-left:20px;padding-right:20px}.layout{grid-template-columns:minmax(220px,245px) minmax(0,1fr);gap:18px}.library-head{display:block}.library-head h1{font-size:1.65rem}.head-buttons{margin-top:14px;flex-wrap:wrap}.wound-grid{grid-template-columns:1fr}.month-nav{gap:10px}.date-row{flex-wrap:wrap;overflow:visible}.date-chip{min-width:52px}.library-item small{overflow-wrap:anywhere}}
@media(prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important;scroll-behavior:auto!important}}
.pod-row-label.is-static{text-decoration:none;cursor:default}.edit-mode{display:inline-flex;align-items:center;gap:.42rem;background:#fff;color:var(--brand);border:1px solid var(--line);padding:.38rem .65rem}.edit-mode svg{width:1rem;height:1rem;fill:currentColor}.edit-mode small{font-size:.7rem;font-weight:850;color:var(--muted)}.edit-mode[aria-pressed="true"]{background:#e5f3ef;border-color:#74aea3;color:#15574f}.edit-mode[aria-pressed="true"] small{color:inherit}.edit-only{display:none!important}body.is-editing .edit-only{display:inline-flex!important}.photo-manage.edit-only{display:none!important}body.is-editing .photo-manage.edit-only{display:block!important}.photo-view-actions{display:flex;gap:6px;align-items:center;flex:none}.photo-label-edit{width:32px;min-width:32px;min-height:32px;padding:.38rem}.photo-label-edit svg{width:15px;height:15px;display:block}
.photo-accordion .chev{display:grid;place-items:center;width:44px;height:44px;border:1px solid var(--line);border-radius:9px;background:#edf5f2;font-size:1.65rem;line-height:1;color:var(--brand)}.photo-accordion .chev::before{content:'›'}.photo-accordion details[open]>summary .chev::before{content:'⌄'}.next-photo-control{display:flex;align-items:center;gap:6px}.angle-advance{min-width:48px;min-height:48px;padding:0;font-size:2rem;line-height:1}.next-options{position:relative}.next-options summary{display:grid;place-items:center;min-width:38px;min-height:38px;cursor:pointer;list-style:none;border:1px solid var(--line);border-radius:8px;background:#fff;color:var(--brand);font-size:0}.next-options summary::-webkit-details-marker{display:none}.next-options summary::before{content:'⌄';font-size:1.3rem;line-height:1}.next-options summary:focus-visible{outline:3px solid var(--focus);outline-offset:2px}.next-options>div{position:absolute;right:0;z-index:4;width:max-content;min-width:190px;margin-top:6px;padding:6px;background:#fff;border:1px solid var(--line);border-radius:10px;box-shadow:var(--shadow)}.next-options button{display:flex;width:100%;justify-content:space-between;gap:12px;background:transparent;color:var(--ink);padding:.55rem .65rem;text-align:left}.next-options button:hover{background:#edf5f2;filter:none}.next-options button[aria-pressed="true"]{color:var(--brand);font-weight:850}.next-options small{color:var(--muted);font-size:.68rem}.next-options button[aria-pressed="true"] small{color:inherit}
.patient-meta .patient-diagnosis{grid-column:1/-1}.patient-diagnosis dd{max-width:54rem}#photo-gallery-card{scroll-margin-top:88px}.gallery-order-toggle{display:grid;place-items:center;flex:none;width:38px;height:38px;min-height:38px;padding:0;border:1px solid var(--line);border-radius:9px;background:#fff;color:var(--brand);font-size:1.35rem;font-weight:850;line-height:1}.gallery-order-toggle:hover{background:#edf5f2;color:var(--brand)}.note-entry{display:flex;align-items:flex-start;gap:8px}.note-mark{flex:none;width:16px;height:16px;margin-top:3px;color:#7a4314}
.patient-picker{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.patient-picker .patient-card{width:100%;max-width:none}
.iconbtn{width:28px;height:28px;min-height:28px;padding:0;font-size:1.05rem;line-height:1}
footer{line-height:1.45}footer span{display:block;color:var(--ink);font-weight:750}footer small{display:block;margin-top:2px;font-size:.72rem}.footer-maker{display:block;margin-top:8px;color:var(--brand);font-size:.72rem;font-weight:750;text-decoration:underline;text-decoration-thickness:1px;text-underline-offset:3px}.footer-maker:hover{color:var(--ink)}
.sync-utility-tray{display:flex;flex-wrap:wrap;align-items:center;column-gap:8px;row-gap:4px;min-height:38px;margin-top:9px;padding:5px 0;border-top:1px solid #c9d9d6}.sync-utility-tray::before{content:'DEVICE';order:2;flex:none;color:#68807c;font-size:.62rem;font-weight:850;letter-spacing:.08em}.sync-utility-tray .sync-status{order:3;display:inline-flex;align-items:center;margin:0;padding:.25rem .55rem;cursor:pointer;border:0;font-size:.7rem}.sync-utility-tray .sync-status:hover{filter:brightness(.96)}.network-info{max-width:420px}.network-info p{color:var(--muted);line-height:1.55}.network-info strong{color:var(--ink)}
.pwa-actions{display:flex;align-items:center;justify-content:center;gap:8px;margin:-14px auto 18px;color:var(--muted);font-size:.72rem}.pwa-actions[hidden]{display:none}.pwa-actions-label{font-weight:800;letter-spacing:.06em;text-transform:uppercase}.pwa-action{min-height:28px;padding:.22rem .5rem;border:1px solid transparent;border-radius:6px;background:transparent;color:var(--muted);font-size:.72rem;font-weight:800}.pwa-action:hover{background:#e8f1ef;color:var(--brand);filter:none}.pwa-sep{color:#a9b8b6;font-weight:400}#pwa-uninstall[hidden]+.pwa-sep{display:none}.cache-facts{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin:12px 0 0}.cache-facts div{padding:8px 10px;border:1px solid var(--line);border-radius:10px;background:#f4f8f7}.cache-facts dt{font-size:.62rem;font-weight:850;letter-spacing:.06em;text-transform:uppercase;color:var(--muted)}.cache-facts dd{margin:2px 0 0;font-size:.85rem;font-weight:700;color:var(--ink);word-break:break-word}.cache-help-title{margin:16px 0 6px;font-size:.8rem;letter-spacing:.05em;text-transform:uppercase;color:var(--muted)}.cache-help{margin:6px 0;border:1px solid var(--line);border-radius:10px;background:#fff}.cache-help summary{display:flex;align-items:center;justify-content:space-between;gap:8px;min-height:44px;padding:.4rem .8rem;cursor:pointer;font-size:.86rem;font-weight:750;list-style:none;touch-action:manipulation}.cache-help summary::-webkit-details-marker{display:none}.cache-help summary::after{content:"";width:7px;height:7px;margin-left:auto;border-right:1.6px solid var(--muted);border-bottom:1.6px solid var(--muted);transform:rotate(45deg);transition:transform .15s}.cache-help[open] summary::after{transform:rotate(225deg)}.cache-help ol{margin:0;padding:0 1rem .7rem 2.1rem;font-size:.84rem;line-height:1.5}.cache-help.is-detected{border-color:var(--brand);box-shadow:inset 3px 0 0 var(--brand)}.cache-detected{padding:.1rem .45rem;border-radius:999px;background:var(--brand);color:#fff;font-size:.62rem;letter-spacing:.05em;text-transform:uppercase}.cache-dialog .row{flex-wrap:wrap}
.pwa-action:focus-visible{outline-offset:1px}.pwa-dialog{width:min(430px,calc(100% - 28px));padding:22px 24px}.pwa-dialog h2{font-size:1.25rem}.pwa-dialog p{margin:.6rem 0 0;color:var(--ink);line-height:1.5}.pwa-dialog .muted{color:var(--muted)}.pwa-dialog .row{margin-top:18px}.pwa-dialog .danger{background:var(--danger);color:#fff}.pwa-spotlight{position:relative;display:inline}.pwa-spotlight-trigger{display:inline;min-height:0;padding:0;border:0;border-radius:0;background:transparent;color:var(--brand);font:inherit;font-weight:750;line-height:inherit;vertical-align:baseline;text-decoration:underline;text-decoration-thickness:1px;text-underline-offset:3px}.pwa-spotlight-trigger:hover{background:transparent;color:var(--ink);filter:none}.pwa-spotlight-trigger:focus-visible{outline:2px solid var(--focus);outline-offset:2px}.pwa-spotlight-popover{position:absolute;z-index:2;left:50%;bottom:calc(100% + 8px);width:max-content;max-width:min(260px,calc(100vw - 56px));padding:9px 11px;border:1px solid #a9c8c1;border-radius:9px;background:#f7fbfa;color:var(--ink);font-size:.76rem;line-height:1.45;text-align:left;transform:translateX(-50%);box-shadow:0 10px 24px rgba(22,50,56,.16)}.pwa-spotlight-popover[hidden]{display:none}.pwa-spotlight-popover::after{content:'';position:absolute;top:100%;left:50%;border:6px solid transparent;border-top-color:#a9c8c1;transform:translateX(-50%)}.pwa-spotlight-popover kbd{display:inline-block;padding:.08rem .3rem;border:1px solid #aec3bf;border-bottom-width:2px;border-radius:4px;background:#fff;color:var(--ink);font:700 .7rem/1.25 ui-monospace,SFMono-Regular,monospace}
.sync-utility-tray .pwa-actions{order:1;flex:1 0 100%;flex-wrap:wrap;justify-content:flex-start;gap:5px;min-width:0;margin:0}.sync-utility-tray .pwa-actions-label{font-size:.62rem}.sync-utility-tray .pwa-action{min-height:26px;padding:.18rem .4rem}
.sync-utility-tray .pwa-actions:not([hidden]){min-height:22px}
.assess-dim-header{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-top:-2px}.assess-dim-title{font-size:.72rem;font-weight:850;letter-spacing:.08em;text-transform:uppercase;color:var(--brand)}.assess-unit-toggle{display:inline-flex;gap:2px;padding:2px;border:1px solid var(--line);border-radius:8px;background:#fff}.assess-unit-btn{min-height:26px;padding:.2rem .45rem;border-radius:6px;background:transparent;color:var(--muted);font-size:.72rem;font-weight:800}.assess-unit-btn:hover{background:#edf5f2;color:var(--brand);filter:none}.assess-unit-btn.is-selected{background:var(--brand);color:#fff}
.sync-card-frame{position:relative;margin-top:18px}.sync-card-frame .sync-card{margin-top:0}.sync-clear{position:absolute;top:7px;right:7px;z-index:1;width:30px;min-height:30px;height:30px;padding:0;border:0;border-radius:50%;background:transparent;color:var(--brand2);font-size:1.3rem;font-weight:500;line-height:1}.sync-clear:hover{background:#d5e6e9;filter:none}
.sync-utility-tray+.sync-card-frame{margin-top:8px}
.sync-device-panel{margin-top:18px;padding:10px;border:1px solid #bad1da;border-radius:12px;background:#f8fbfb}.sync-device-panel .sync-utility-tray{margin-top:0;padding:0 0 8px;border-top:0;border-bottom:1px solid #c9d9d6}.sync-device-panel .sync-card-frame{margin-top:8px}.sync-device-panel .sync-card{margin-top:0;border:0;border-radius:8px;box-shadow:none}.sync-device-panel #syncInfo:not(:empty){margin:7px 2px 0}
.account-trigger{min-height:0;padding:.25rem 0;border:0;border-radius:0;background:transparent;color:var(--muted);font-size:.86rem;font-weight:700;box-shadow:none}.account-trigger:hover{background:transparent;color:var(--ink);filter:none;text-decoration:underline;text-decoration-thickness:1px;text-underline-offset:3px}
.top-actions #editMode{display:none}.edit-mode-bar{position:sticky;top:68px;z-index:9;display:flex;align-items:center;justify-content:space-between;gap:14px;margin:0 0 22px;padding:9px 12px;border:1px solid var(--line);border-radius:11px;background:#fff;box-shadow:0 8px 18px rgba(22,50,56,.08)}.edit-mode-bar>span{display:flex;align-items:baseline;gap:8px;min-width:0}.edit-mode-bar strong{font-size:.78rem;letter-spacing:.06em;text-transform:uppercase}.edit-mode-bar small{color:var(--muted);font-size:.75rem}.edit-mode-bar #editMode{display:inline-flex;margin-left:auto}
.angle-nav-spacer{display:block;min-width:44px}.angle-nav{font-weight:850}.wound-photo-meta{display:flex;align-items:flex-start;justify-content:space-between;gap:8px;flex-wrap:wrap;margin:0 0 8px}.wound-photo-meta-spacer{flex:1;min-width:0}.photo-date-navigation{display:flex;align-items:center;gap:8px;padding:5px 6px 5px 10px;border:1px solid var(--line);border-radius:10px;background:#f4f8f7;color:var(--muted)}.card-date-navigation{width:fit-content;margin:0}.assess-panel{display:flex;flex-wrap:wrap;align-items:center;gap:6px 9px;width:fit-content;max-width:min(100%,34rem);margin-left:auto;padding:5px 8px;border:1px solid var(--line);border-radius:10px;background:#f4f8f7;color:var(--muted);min-height:0;font-weight:500;text-align:left;box-shadow:none}.assess-panel:hover{filter:none;background:#eaf2f0}.assess-chip{display:flex;flex-direction:column;gap:0;min-width:0}.assess-chip small{font-size:.58rem;font-weight:850;letter-spacing:.05em;text-transform:uppercase;color:#8a9aa0;line-height:1.1}.assess-panel.is-empty{padding:4px 7px;gap:5px 7px}.assess-panel.is-empty .assess-chip small{font-size:.54rem;color:#93a2a4}.assess-chip.is-set small{color:#5d7370}.assess-chip.is-set b{font-size:.76rem;font-weight:800;color:var(--ink);line-height:1.15;font-variant-numeric:tabular-nums}.missing .assess-panel{background:#eef1f1;border-color:#d2d9d8}.missing .assess-chip.is-set b{color:#3d5053}.assess-fields{display:grid;gap:10px;margin:0;padding:12px 12px 4px;border:1px solid var(--line);border-radius:10px;background:#f7fbfa}.assess-fields legend{padding:0 .3rem;font-size:.72rem;font-weight:850;letter-spacing:.08em;text-transform:uppercase;color:var(--brand)}.assess-dims{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}.assess-dims input{padding:.5rem .55rem}.photo-date-navigation>span{font-size:.68rem;font-weight:850;letter-spacing:.06em;text-transform:uppercase}.photo-date-navigation>div{display:flex;gap:5px}.photo-date-navigation button{min-height:32px;padding:.34rem .58rem;font-size:.75rem}.date-jump{position:relative;display:flex}.photo-date-navigation .date-jump-toggle,.photo-lightbox .lightbox-date-navigation .date-jump-toggle{min-width:28px;min-height:32px;padding:0 .3rem;display:inline-flex;align-items:center;justify-content:center;background:transparent;border-color:transparent;box-shadow:none;color:#7d9094;touch-action:manipulation}.photo-date-navigation .date-jump-toggle:hover,.date-jump-toggle[aria-expanded="true"]{color:var(--brand);background:rgba(23,63,67,.06)}.photo-lightbox .lightbox-date-navigation .date-jump-toggle{color:#8fa4a2}.photo-lightbox .lightbox-date-navigation .date-jump-toggle:hover,.photo-lightbox .date-jump-toggle[aria-expanded="true"]{color:#e8f0ee;background:rgba(255,255,255,.07)}.date-jump-toggle svg{width:10px;height:10px;transition:transform .15s ease}.date-jump-toggle[aria-expanded="true"] svg{transform:rotate(180deg)}.date-jump-menu{position:absolute;right:0;top:calc(100% + 4px);z-index:25;display:flex;flex-direction:column;gap:1px;min-width:8.5rem;padding:3px;border:1px solid rgba(23,63,67,.1);border-radius:8px;background:rgba(255,255,255,.97);box-shadow:0 4px 14px rgba(22,50,56,.08)}.date-jump-menu[hidden]{display:none}.date-jump-span{margin:2px 0 0;padding:.3rem .55rem .2rem;border-top:1px solid rgba(23,63,67,.08);font-size:.64rem;font-weight:500;color:#8a9aa0;text-align:center;font-variant-numeric:tabular-nums}.date-jump-span[hidden]{display:none}.photo-lightbox .date-jump-span{border-top-color:rgba(255,255,255,.08);color:#7f9290}.photo-date-navigation .date-jump-menu button,.photo-lightbox .lightbox-date-navigation .date-jump-menu button{display:flex;align-items:center;gap:7px;min-height:40px;width:100%;padding:.25rem .55rem;border:0;border-radius:6px;background:transparent;box-shadow:none;color:var(--muted);font-size:.72rem;font-weight:600;text-align:left;touch-action:manipulation}.photo-date-navigation .date-jump-menu button:hover{background:rgba(23,63,67,.05);color:var(--brand)}.date-jump-menu button>span{flex:1}.date-jump-icon{flex:none;opacity:.7}.date-jump-menu small{font-size:.7rem;font-weight:500;color:#8a9aa0;font-variant-numeric:tabular-nums}.photo-lightbox .date-jump-menu{background:rgba(24,36,38,.97);border-color:rgba(255,255,255,.08);box-shadow:0 4px 14px rgba(0,0,0,.25)}.photo-lightbox .lightbox-date-navigation .date-jump-menu button{color:#b7c9c5}.photo-lightbox .lightbox-date-navigation .date-jump-menu button:hover{background:rgba(255,255,255,.06);color:#e8f0ee}.photo-lightbox .date-jump-menu small{color:#8a9aa0}.angle-date-flash{position:fixed;z-index:30;top:0;left:0;margin:0;pointer-events:none;padding:.34rem .6rem;border-radius:8px;background:#173f43;color:#fff;font-size:.75rem;font-weight:800;line-height:1.2;box-shadow:var(--shadow);white-space:nowrap;animation:angle-date-flash 1.8s ease forwards}@keyframes angle-date-flash{0%,72%{opacity:1}100%{opacity:0}}.lightbox-context{flex:none;margin:4px 48px 12px 0}.photo-lightbox .lightbox-context h2{margin:.12rem 0;color:#e8f0ee}.photo-lightbox #lightbox-date{color:#b7c9c5}.photo-lightbox #lightbox-wound{margin:0;color:#b7c9c5;font-size:.86rem}.photo-lightbox .lightbox-meta{display:flex;align-items:flex-start;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-top:10px}.photo-lightbox .lightbox-date-navigation{width:fit-content;margin:0;border-color:#314244;background:#182426;color:#b7c9c5}.photo-lightbox .lightbox-date-navigation button{background:#223336;color:#e8f0ee;border-color:#43585a}.photo-lightbox .lightbox-assess{background:#182426;border-color:#314244;color:#b7c9c5}.photo-lightbox .lightbox-assess:hover{filter:none;background:#223336}.photo-lightbox .assess-chip small{color:#8a9aa0}.photo-lightbox .assess-chip.is-set small{color:#9eb0ad}.photo-lightbox .assess-chip.is-set b{color:#e8f0ee}
.photo-lightbox{position:relative}
.lightbox-keys{position:absolute;left:50%;bottom:16px;z-index:5;transform:translateX(-50%);display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:.45rem .95rem;max-width:calc(100% - 24px);margin:0;padding:.55rem .9rem;border-radius:9px;background:#111;color:#fff;font-size:.78rem;font-weight:750;line-height:1.3;box-shadow:0 10px 28px rgba(0,0,0,.45);pointer-events:none}
.lightbox-keys[hidden]{display:none}
.lightbox-keys kbd{display:inline-block;padding:.1rem .38rem;border:1px solid #3a3a3a;border-radius:5px;background:#1c1c1c;font:inherit;font-weight:800;font-size:.72rem}
@media(max-width:700px){.patient-picker{grid-template-columns:1fr}.edit-mode-bar{top:99px}.angle-nav{font-size:.78rem}.wound-photo-meta,.photo-lightbox .lightbox-meta{flex-direction:column;align-items:stretch}.wound-photo-meta .photo-date-navigation,.wound-photo-meta .assess-panel{width:100%;margin-left:0;justify-content:space-between}.wound-photo-meta .assess-panel{max-width:none}.assess-dims{grid-template-columns:1fr}.lightbox-context{margin-right:40px}.photo-lightbox .lightbox-assess{max-width:100%}}
.day-counts{margin:.15rem 0 0;color:#0f4f44;font-size:.95rem;font-weight:800}#date-view{overflow-anchor:none}.wound-card{overflow-anchor:none}#date-view.is-loading{min-height:240px}.date-loading{display:flex;align-items:center;justify-content:center;gap:12px;min-height:240px;padding:36px 16px;color:var(--muted);font-weight:750}.date-spinner{width:34px;height:34px;border:3px solid #d5e4e0;border-top-color:var(--brand);border-radius:50%;animation:date-spin .7s linear infinite}@keyframes date-spin{to{transform:rotate(360deg)}}.pod-board{display:flex;align-items:stretch}.pod-labels{flex:none;display:flex;flex-direction:column;justify-content:flex-end;gap:4px;width:10.75rem;padding:13px 10px 13px 12px;background:#fff}.pod-row-label{display:block;width:100%;height:28px;min-height:28px;padding:0;overflow:hidden;border:0;border-radius:0;background:transparent;color:#0f4f44;font-size:.72rem;font-weight:800;line-height:28px;text-align:right;text-decoration:underline;text-decoration-thickness:1px;text-underline-offset:2px;text-overflow:ellipsis;white-space:nowrap}.pod-row-label:hover{background:transparent;color:#0a454f;filter:none}.pod-scroll{display:flex;align-items:stretch;gap:7px;overflow-x:auto;flex:1;min-width:0;padding:13px;scrollbar-width:thin}.pod-scroll.has-note-badges{padding-bottom:52px}.pod-day{display:flex;flex-direction:column;align-items:stretch;min-width:68px;flex:none}.pod-day[hidden]{display:none}.pod-day .date-chip{min-width:68px}.pod-stack{display:flex;flex-direction:column;gap:4px;margin-top:auto;padding-top:6px}.pod-stack.has-badge-gap{padding-top:42px}.pod-num{display:grid;place-items:center;height:28px;min-width:52px;border-radius:7px;background:#e7f3ef;color:#0f4f44;font-size:.8rem;font-weight:800;font-variant-numeric:tabular-nums}.pod-num.is-blank{background:transparent}.pod-actions{padding:0 12px 12px}.pod-actions .small{min-height:32px}dialog form.count-row-remove{margin-top:1.5rem}
.sidebar-toggle{display:none}.side-title-actions{display:flex;align-items:center;gap:6px;flex:none}
/* Controlled visual contrast: preserve the clinical palette and depth while
   giving neighboring regions intentionally different visual roles. */
:root{--canvas:#f2f7f5;--surface-tint:#f7fbfa;--surface-well:#e8f1ef;--line-strong:#bfd3ce;--shadow-raised:0 18px 42px rgba(22,50,56,.11),0 3px 8px rgba(22,50,56,.05);--shadow-soft:0 9px 24px rgba(22,50,56,.075);--shadow-inset:inset 0 1px 0 rgba(255,255,255,.9),inset 0 0 0 1px rgba(22,78,99,.025),inset 0 8px 20px rgba(22,50,56,.035)}
html{background:var(--canvas)}body{background:radial-gradient(circle at 92% 8%,rgba(137,197,184,.12),transparent 25rem),linear-gradient(180deg,#f8fbfa 0,#f2f7f5 26rem,var(--canvas) 100%)}
.topbar{background:rgba(255,255,255,.94);border-bottom-color:#cbdcd8;box-shadow:0 4px 16px rgba(22,50,56,.055);backdrop-filter:blur(12px)}
.wordmark span,.brandmark{background:linear-gradient(145deg,#1a6673,#123f58);box-shadow:0 6px 14px rgba(15,92,105,.22)}
.app{padding-top:24px}.crumb{margin-bottom:14px;color:#6a7d80;font-size:.82rem;font-weight:700}.crumb strong{color:var(--ink)}
.edit-mode-bar{border-color:#c9dcd7;background:linear-gradient(90deg,#f8fbfa,#fff 44%);box-shadow:var(--shadow-soft)}
.patient-facts{margin-bottom:28px;padding:13px 16px;border-color:#c4d7d2;background:linear-gradient(180deg,#edf5f2,#e8f1ef);box-shadow:var(--shadow-inset)}
.patient-facts .compact-avatar{border:1px solid rgba(22,50,56,.16);box-shadow:0 5px 11px rgba(22,50,56,.16)}.patient-facts-edit{margin-left:auto;flex:none;align-self:center;min-height:36px;padding:.42rem .95rem}.avatar-editor{display:block}.avatar-choices{display:grid;gap:8px}.avatar-choices-label{margin:0;font-weight:700;color:#29484e}.avatar-choices .check{font-weight:650}.avatar-keep{align-items:center;gap:10px}.avatar-picker{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:8px}.avatar-pick{position:relative;display:block;margin:0;cursor:pointer}.avatar-pick input{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}.avatar-pick img,.avatar-pick .avatar-blank{display:block;width:100%;aspect-ratio:1;object-fit:cover;border-radius:50%;border:2px solid transparent;background:#eef3f2}.avatar-pick .avatar-blank{display:flex;align-items:center;justify-content:center;color:#8aa09c}.avatar-pick .avatar-blank svg{display:block;width:52%;height:auto}.avatar-pick input:checked+img,.avatar-pick input:checked+.avatar-blank{border-color:var(--brand);box-shadow:0 0 0 2px #fff,0 0 0 4px var(--brand)}.avatar-pick input:focus-visible+img,.avatar-pick input:focus-visible+.avatar-blank{outline:3px solid var(--focus);outline-offset:2px}#patient-edit{width:min(640px,calc(100% - 28px))}.weight-editor{display:flex;align-items:center;gap:8px}.weight-editor input[name=weight]{flex:1;min-width:0}
.patient-facts strong{color:#60777a}.weight-value{color:#173f43}
.layout{align-items:start}.sidebar{padding:18px 16px;border:1px solid #c8dad6;border-radius:18px;background:linear-gradient(165deg,#edf6f3 0,#f8fbfa 56%,#edf4f5 100%);box-shadow:var(--shadow-inset),0 10px 26px rgba(22,50,56,.055)}
.side-title{margin-bottom:12px;padding-bottom:13px;border-bottom:1px solid #c9d9d6}.side-title h2{margin:.18rem 0 0;font-size:1.25rem;line-height:1.2}.side-title .eyebrow{color:#51716d}
.library-list{gap:6px}.library-item{position:relative;padding:12px 11px;border-color:transparent;background:rgba(255,255,255,.28);transition:transform .16s ease,box-shadow .16s ease,background .16s ease}.library-item:hover{background:rgba(255,255,255,.78);box-shadow:0 5px 13px rgba(22,50,56,.055)}
.library-item.selected{z-index:1;border-color:#9fc9bf;background:linear-gradient(135deg,#fff 0,#eff8f5 100%);box-shadow:0 10px 24px rgba(22,50,56,.105),0 2px 5px rgba(22,50,56,.06);transform:translateX(3px)}
.library-item.selected::before{content:'';position:absolute;inset:8px auto 8px -1px;width:4px;border-radius:0 4px 4px 0;background:linear-gradient(180deg,#1b7b79,#0f5c69)}
.library-item.selected strong{color:#0e4f59}.library-item:not(.selected) strong{font-weight:720;color:#385157}.library-item:not(.selected) small{color:#718285}
.sync-device-panel{border-color:#b8d0d8;background:linear-gradient(155deg,#f8fbfb,#e7f1f5);box-shadow:inset 0 2px 10px rgba(22,78,99,.055)}
.content{position:relative;overflow-anchor:none}.library-head{position:relative;overflow:hidden;padding:27px 28px;border-color:#b9d3cd;background:linear-gradient(135deg,#fff 0,#fbfdfc 53%,#eaf5f1 100%);box-shadow:var(--shadow-raised)}
.library-head::before{content:'';position:absolute;inset:0 0 auto;height:5px;background:linear-gradient(90deg,#0f5c69 0,#2b9187 46%,#8ec8b8 100%)}
.library-head.noted{border-left-color:#bb7c20}.library-head h1{max-width:18ch;margin:.28rem 0 .4rem;font-size:2.15rem;line-height:1.08;letter-spacing:-.025em}.library-head p{max-width:62ch;font-size:1.02rem}.library-head small{color:#60777a;font-weight:700}
.type{border:1px solid #bee0d6;background:#dff2ec;color:#17644f;letter-spacing:.055em;box-shadow:inset 0 1px 0 rgba(255,255,255,.8)}
.head-buttons{padding-top:2px}.head-buttons .ghost{background:rgba(255,255,255,.82)}
.view-switch{margin-top:20px;padding:5px;border-color:#c7dad5;background:#e7f0ee;box-shadow:inset 0 2px 7px rgba(22,50,56,.07),0 4px 12px rgba(22,50,56,.045)}
.view-switch a{padding:.55rem 1.05rem}.view-switch a[aria-current="page"]{box-shadow:0 5px 12px rgba(15,92,105,.2)}
.timeline{margin:28px 0 31px;border-color:#b8d0ca;background:linear-gradient(180deg,#e7f1ee 0,#edf5f3 100%);box-shadow:var(--shadow-inset),0 10px 22px rgba(22,50,56,.06)}
.month-nav{padding:14px 16px;border-bottom-color:#bed2cd;background:rgba(255,255,255,.72)}.month-nav strong{color:#173f43;font-size:1.02rem}.month-nav a{font-weight:760}.month-nav .month-nav-disabled{color:var(--muted);opacity:.45;font-weight:760;cursor:default}
.pod-board{background:linear-gradient(180deg,rgba(255,255,255,.28),rgba(223,239,234,.42))}.pod-labels{border-right:1px solid #c8dad6;background:linear-gradient(90deg,#f8fbfa,#eef5f3)}.pod-scroll{padding-top:15px}
.date-chip{border-color:#c5d6d2;background:linear-gradient(180deg,#f8faf9,#edf1f0);box-shadow:0 3px 0 rgba(70,103,101,.11),0 5px 10px rgba(22,50,56,.04)}.date-chip.idle{background:linear-gradient(180deg,#edf0ef,#e3e8e6);color:#738386;box-shadow:inset 0 2px 5px rgba(22,50,56,.055)}.date-chip.has-photos{border-color:#77b7aa;background:linear-gradient(180deg,#e5f6f0,#cde9e1);box-shadow:0 3px 0 #9bc9be,0 6px 12px rgba(15,92,105,.1)}.date-chip.current{outline:3px solid #0f5c69;outline-offset:2px;box-shadow:0 4px 0 #0f5c69,0 10px 18px rgba(15,92,105,.2);transform:translateY(-2px)}
.pod-num{border:1px solid #d3e5e0;background:#e0efea}.pod-num.is-blank{border-color:transparent;background:transparent}
.day-head{position:relative;margin:37px 0 17px;padding:3px 0 3px 17px;border-left:5px solid #25847c}.day-head::after{content:'';position:absolute;left:0;right:0;bottom:-10px;height:1px;background:linear-gradient(90deg,#b9d2cc,transparent 76%)}.day-head h2{font-size:1.58rem;line-height:1.18;letter-spacing:-.015em}.day-head .eyebrow{color:#20736c}.day-counts{color:#176359}
.wound-grid{gap:22px}.wound-card{position:relative;padding:22px;border-color:#ccdcd8;background:#fff;box-shadow:var(--shadow-soft)}.wound-card.has-photos{overflow:hidden;border-color:#82beb2;background:linear-gradient(150deg,#fff 0,#fff 62%,#f0f8f5 100%);box-shadow:var(--shadow-raised)}.wound-card.has-photos::before{content:'';position:absolute;inset:0 0 auto;height:4px;background:linear-gradient(90deg,#148174,#5fb4a2 70%,#b6dfd3)}.wound-card.missing{border-color:#c7d2d0;background:linear-gradient(145deg,#e9eeee,#e1e8e7);box-shadow:inset 0 2px 11px rgba(22,50,56,.065),0 5px 13px rgba(22,50,56,.035)}
.wound-title{padding-bottom:13px;border-bottom:1px solid #dce7e4}.missing .wound-title{border-bottom-color:#ccd7d5}.wound-card.is-collapsed .wound-title{padding-bottom:0;border-bottom:0}.wound-collapse{background:#edf5f2;border-color:#c5d6d2;box-shadow:0 3px 8px rgba(22,50,56,.06)}.wound-title h3{font-size:1.25rem;line-height:1.2}.wound-title small{color:#61777a;font-weight:650}
.state{display:inline-flex;width:fit-content;margin-bottom:3px;padding:3px 7px;border:1px solid #b9ddd3;border-radius:999px;background:#e3f3ee;color:#176c5b;font-size:.68rem}.missing .state{border-color:#c8d1cf;background:#f1f3f2;color:#657578}
.wound-notes-panel{box-shadow:inset 4px 0 0 #99550e,0 5px 12px rgba(153,85,14,.05)}.angle-set{margin:15px 0;padding:12px;border:1px solid #ccddd9;border-radius:14px;background:linear-gradient(180deg,#eff6f4,#e8f1ef);box-shadow:inset 0 3px 12px rgba(22,50,56,.055)}.angle-frames figure{border-color:#b7cac6;box-shadow:0 10px 24px rgba(8,25,28,.13)}.angle-frames figcaption{background:#fff}.no-photo{border-color:#afc4c0;background:#edf2f1;box-shadow:inset 0 3px 10px rgba(22,50,56,.055)}
.photo-date-navigation,.assess-panel{border-color:#c4d7d2;background:#edf4f2;box-shadow:inset 0 2px 6px rgba(22,50,56,.04)}
.section-title{margin-top:43px;padding-top:25px;border-top:1px solid #c9d9d6}.section-title h2{font-size:1.35rem}.manage-list{overflow:hidden;border-color:#c6d8d4;background:#eaf2f0;box-shadow:inset 0 2px 9px rgba(22,50,56,.055)}.manage-list>div{background:rgba(255,255,255,.72);border-bottom-color:#d4e1de}.manage-list>div:nth-child(even){background:rgba(247,251,250,.55)}
.patient-card{border-color:#c1d6d1;background:linear-gradient(145deg,#fff 0,#fff 65%,#eef6f3 100%);box-shadow:var(--shadow-raised)}.patient-card .patient-meta{margin-left:-4px;margin-right:-4px;padding:16px 12px 7px;border-top-color:#c8d9d5;background:linear-gradient(180deg,rgba(238,245,243,.6),transparent);border-radius:0 0 11px 11px}.patient-open .avatar{box-shadow:0 9px 20px rgba(8,24,27,.2)}
.login-card{position:relative;overflow:hidden;border-color:#bfd5d0;background:linear-gradient(150deg,#fff 0,#fff 72%,#edf7f3 100%);box-shadow:0 28px 80px rgba(25,61,65,.17)}.login-card::before{content:'';position:absolute;inset:0 0 auto;height:5px;background:linear-gradient(90deg,#164e63,#2a8b84,#91cabc)}
@media(max-width:980px){.layout{gap:18px}.sidebar{padding:15px 13px}.library-head{padding:24px}.library-head h1{font-size:1.9rem}.wound-card{padding:18px}}
@media(max-width:700px){body{background:linear-gradient(180deg,#f8fbfa,var(--canvas) 30rem)}.patient-facts{margin-bottom:18px}.avatar-picker{grid-template-columns:repeat(4,minmax(0,1fr))}.sidebar{padding:13px;border-radius:14px}.library-item.selected{transform:none}.library-head{padding:21px 18px}.library-head h1{font-size:1.72rem}.timeline{margin-top:20px}.day-head{margin-top:30px}.wound-card{padding:16px}.angle-set{margin-left:-5px;margin-right:-5px;padding:8px}.section-title{margin-top:34px}}
@media(min-width:701px) and (max-width:1180px){
  .sidebar-toggle{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:.42rem .78rem;font-size:.8rem;font-weight:800}
  .side-title-actions .iconbtn{width:44px;height:44px;min-height:44px}
  .layout:not(.is-sidebar-collapsed) .side-title{flex-direction:column;align-items:stretch;gap:8px}
  .layout:not(.is-sidebar-collapsed) .side-title-actions{justify-content:flex-end}
  .layout:not(.is-sidebar-collapsed) .sidebar-toggle{flex:1}
  .layout.is-sidebar-collapsed{grid-template-columns:minmax(0,1fr)}
  .layout.is-sidebar-collapsed .sidebar{position:static;padding:10px 12px;background:#fff;border:1px solid var(--line);border-radius:12px}
  .layout.is-sidebar-collapsed .side-title{margin-bottom:0;align-items:center}
  .layout.is-sidebar-collapsed .side-title h2{display:none}
  .layout.is-sidebar-collapsed .sidebar-body{display:none}
}

/* Accountability-style timeline scale: a quiet segmented control and yearly month overview. */
.timeline-scale-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 16px;border-bottom:1px solid var(--line)}
.timeline-scale{display:flex;border:1px solid var(--line);padding:3px;gap:3px;background:var(--paper);border-radius:8px}
.timeline-scale button{border:0;min-height:44px;padding:6px 13px;background:transparent;color:var(--muted);box-shadow:none}
.timeline-scale button[aria-pressed="true"]{background:var(--brand);color:white}
.timeline-months{padding:0 16px 16px}.timeline-year-nav{display:flex;align-items:center;justify-content:space-between;margin:14px 0;gap:12px}
.timeline-year-nav button{min-width:44px;min-height:44px}.timeline-year-nav button:disabled{opacity:.4;cursor:default}
.timeline-month-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
.timeline-month{display:block;min-width:0;min-height:100px;padding:15px;background:var(--paper);border:1px solid var(--line);border-radius:8px;color:var(--ink)}
.timeline-month:hover,.timeline-month.current{border-color:var(--brand)}.timeline-month.current{background:var(--soft)}.timeline-month strong{font-size:1.3rem}
.timeline-month span{display:block;font-size:.75rem;color:var(--muted);margin-top:12px}.timeline-month-meter{display:flex;gap:2px;margin-top:10px;height:15px;align-items:stretch}
.timeline-month-meter i{flex:1;min-width:0;background:var(--line);border-radius:2px}.timeline-month-meter i.active{background:var(--brand)}
.timeline-days[hidden],.timeline-months[hidden],[data-timeline-year][hidden]{display:none!important}
@media(max-width:980px){.timeline-month-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:560px){.timeline-month-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.timeline-scale-heading{flex-wrap:wrap}}
.offline-group{display:inline-flex;align-items:center;gap:5px}
.top-offline{margin-right:4px}
.nav-sep{align-self:stretch;width:1px;min-height:28px;margin:4px 8px;background:var(--line,#cbdcd8)}
.top-actions .top-offline{order:-2}.top-actions .nav-sep{order:-1}
.offline-mode{display:inline-flex;align-items:center;gap:.45rem;min-height:36px;padding:.38rem .8rem;border:1px solid var(--brand);border-radius:999px;background:var(--brand);color:#fff;font-weight:800;box-shadow:0 4px 12px rgba(15,92,105,.22);cursor:pointer}
.offline-mode svg{width:1.05rem;height:1.05rem;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;flex:none}
.offline-mode small{font-size:.68rem;font-weight:850;letter-spacing:.03em;border-radius:999px;padding:.08rem .5rem;background:rgba(255,255,255,.2);color:#fff}
.offline-mode.is-on{background:#9a4d00;border-color:#9a4d00;box-shadow:0 0 0 3px rgba(154,77,0,.18),0 4px 12px rgba(154,77,0,.25)}
.offline-mode.is-on small{background:#fff;color:#9a4d00}
.offline-mode.is-busy small{background:#fff;color:var(--brand)}
.offline-mode:focus-visible,.info-i:focus-visible{outline:3px solid var(--focus);outline-offset:2px}
.offline-mode[disabled]{opacity:.7;cursor:progress}
.info-i{display:inline-grid;place-items:center;width:28px;height:28px;min-height:28px;padding:0;border:1.5px solid var(--brand);border-radius:50%;background:#fff;color:var(--brand);font:italic 800 .95rem/1 Georgia,"Times New Roman",serif;box-shadow:none;cursor:pointer}
.offline-mode.big{min-height:46px;padding:.55rem 1.05rem;font-size:1rem}
.offline-cache-slot{margin:16px 0 4px;padding:14px 16px;border:1px solid var(--line);border-radius:12px;background:var(--soft)}
.offline-cache-head{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}.offline-cache-head h3{margin:0;font-size:1rem}
.offline-facts{margin-top:10px}.offline-cache-slot .row{margin-top:8px}
.offline-info,.offline-dialog{width:min(520px,calc(100% - 28px))}
.offline-lead{margin:4px 0 10px;font-size:1.12rem;font-weight:800;color:var(--brand)}
.offline-art{display:block;width:100%;height:auto;max-height:200px;margin:12px 0 4px;border-radius:12px;border:1px solid var(--line)}
.offline-points{margin:.6rem 0 0;padding-left:1.1rem;color:var(--ink);line-height:1.5}.offline-points li+li{margin-top:.3rem}
.offline-patient-list{margin:14px 0 0;padding:0;border:0}
.offline-patient-row{display:flex;align-items:center;gap:10px;padding:10px 12px;border:1px solid var(--line);border-radius:10px;background:#fff;cursor:pointer}.offline-patient-row+.offline-patient-row{margin-top:8px}
.offline-patient-row input{width:20px;height:20px;accent-color:var(--brand);flex:none}.offline-patient-row span{flex:1;min-width:0}.offline-patient-row small{color:var(--muted);white-space:nowrap}
.offline-estimate{margin:12px 0 0;font-weight:700}
.offline-warn{margin:10px 0 0;padding:9px 11px;border:1px solid #f0cf96;border-radius:9px;background:#fff6e5;color:#7a3e00}
.offline-progress{display:block;width:100%;height:12px;margin-top:12px;accent-color:var(--brand)}.offline-progress[hidden]{display:none}
.offline-failures{margin-top:8px;font-size:.85rem}.offline-failures ul{max-height:140px;overflow:auto;margin:6px 0 0;padding-left:1.1rem}
.offline-start{background:var(--brand);color:#fff;border-color:var(--brand)}
@media(max-width:700px){.offline-mode>span{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}.offline-mode{padding:.38rem .6rem}}
CSS;}
function js():string{return <<<'JS'
const showModal=id=>document.getElementById(id)?.showModal();
(function(){
  const layout=document.querySelector('.layout');
  const toggle=document.getElementById('sidebar-toggle');
  if(!layout||!toggle)return;
  const mq=window.matchMedia('(min-width:701px) and (max-width:1180px)');
  const key='postop-sidebar-collapsed';
  function pref(next){
    try{
      if(next===undefined)return localStorage.getItem(key)==='1';
      localStorage.setItem(key,next?'1':'0');
    }catch(e){return false;}
  }
  function apply(){
    const tablet=mq.matches;
    const collapsed=tablet&&pref();
    layout.classList.toggle('is-sidebar-collapsed',collapsed);
    toggle.setAttribute('aria-expanded',collapsed?'false':'true');
    toggle.textContent=collapsed?'Show libraries':'Hide libraries';
  }
  toggle.addEventListener('click',()=>{pref(!layout.classList.contains('is-sidebar-collapsed'));apply()});
  mq.addEventListener('change',apply);
  apply();
})();
function bindWoundCards(root=document){
  const cards=[...root.querySelectorAll('.wound-card[data-wound-id]')];
  if(!cards.length)return;
  function storageKey(card){
    return 'postop-wound-collapsed:'+[card.dataset.patientId||'',card.dataset.libraryId||'',card.dataset.woundId||''].join(':');
  }
  function readCollapsed(card){
    try{return localStorage.getItem(storageKey(card))==='1';}catch(e){return false;}
  }
  function writeCollapsed(card,collapsed){
    try{
      const key=storageKey(card);
      if(collapsed)localStorage.setItem(key,'1');
      else localStorage.removeItem(key);
    }catch(e){}
  }
  function apply(card,collapsed){
    card.classList.toggle('is-collapsed',collapsed);
    const btn=card.querySelector('.wound-collapse');
    if(!btn)return;
    const name=card.querySelector('.wound-title h3')?.textContent?.trim()||'wound';
    btn.setAttribute('aria-expanded',collapsed?'false':'true');
    btn.setAttribute('aria-label',(collapsed?'Expand ':'Collapse ')+name);
    const label=btn.querySelector('.wound-collapse-label');
    if(label)label.textContent=collapsed?'Expand':'Collapse';
  }
  cards.forEach(card=>{
    if(card.dataset.collapseBound==='1'){
      apply(card,readCollapsed(card));
      return;
    }
    card.dataset.collapseBound='1';
    apply(card,readCollapsed(card));
    card.querySelector('.wound-collapse')?.addEventListener('click',()=>{
      const next=!card.classList.contains('is-collapsed');
      writeCollapsed(card,next);
      apply(card,next);
    });
  });
}
bindWoundCards();
const accountTrigger=document.getElementById('account-trigger');
if(accountTrigger)document.querySelector('.top-actions')?.prepend(accountTrigger);
const editMode=document.getElementById('editMode');
const editModeBar=document.getElementById('edit-mode-bar');
if(editMode&&!document.querySelector('.photo-label-edit.edit-only')){editMode.hidden=true;editModeBar?.remove()}
else if(editMode&&editModeBar){editModeBar.append(editMode);editModeBar.hidden=false}
if(editMode){
  editMode.addEventListener('click',()=>{
    const enabled=editMode.getAttribute('aria-pressed')!=='true';
    editMode.setAttribute('aria-pressed',String(enabled));
    editMode.querySelector('small').textContent=enabled?'On':'Off';
    document.body.classList.toggle('is-editing',enabled);
  });
}
document.querySelector('[data-gallery-tab][aria-current="page"]')?.addEventListener('click',event=>{
  event.preventDefault();
  document.getElementById('photo-gallery-card')?.scrollIntoView({
    block:'start',
    behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'
  });
});
document.querySelectorAll('.weight-control').forEach(el=>{
  const kg=parseFloat(el.dataset.kg), lb=parseFloat(el.dataset.lb);
  const value=el.querySelector('.weight-value');
  const buttons=[...el.querySelectorAll('[data-unit]')];
  function paint(unit){
    const n=unit==='lb'?lb:kg;
    value.textContent=(Number.isFinite(n)?n.toFixed(1):'—')+' '+unit;
    buttons.forEach(b=>b.setAttribute('aria-pressed',b.dataset.unit===unit?'true':'false'));
  }
  buttons.forEach(b=>b.addEventListener('click',e=>{e.preventDefault();e.stopPropagation();paint(b.dataset.unit)}));
});
document.querySelectorAll('[data-weight-editor]').forEach(el=>{
  const input=el.querySelector('input[name=weight]');
  const unit=el.querySelector('input[name=weight_unit]');
  const buttons=[...el.querySelectorAll('[data-weight-unit]')];
  const factor=2.2046226218;
  buttons.forEach(b=>b.addEventListener('click',()=>{
    const next=b.dataset.weightUnit;
    if(!input||!unit||unit.value===next)return;
    const n=parseFloat(input.value);
    if(Number.isFinite(n))input.value=(next==='lb'?n*factor:n/factor).toFixed(1);
    unit.value=next;
    buttons.forEach(btn=>btn.setAttribute('aria-pressed',btn.dataset.weightUnit===next?'true':'false'));
  }));
});
document.querySelectorAll('[data-avatar-editor]').forEach(editor=>{
  const file=editor.querySelector('input[type=file]');
  file?.addEventListener('change',()=>{
    const upload=editor.querySelector('input[value=upload]');
    if(file.files?.length&&upload)upload.checked=true;
  });
});
const dimensionFactors={cm:1,mm:.1,in:2.54};
function bindAssessFields(fieldset){
  if(fieldset.dataset.bound==='1')return;
  fieldset.dataset.bound='1';
  const inputs=[...fieldset.querySelectorAll('[data-dimension-input]')];
  const buttons=[...fieldset.querySelectorAll('[data-dimension-unit]')];
  const labels=[...fieldset.querySelectorAll('.dimension-unit-label')];
  const status=fieldset.querySelector('[data-dimension-status]');
  let unit='cm';
  const number=value=>{const n=Number.parseFloat(String(value).trim());return Number.isFinite(n)?n:null};
  const display=(value,next)=>{
    const n=number(value);if(n===null)return value;
    const decimals=next==='in'?2:next==='mm'?1:2;
    return Number((n/dimensionFactors[next]).toFixed(decimals)).toString();
  };
  const rememberCm=input=>{
    const n=number(input.value);
    input.dataset.cm=n===null?'':String(n*dimensionFactors[unit]);
  };
  const paint=next=>{
    inputs.forEach(rememberCm);
    unit=next;
    inputs.forEach(input=>{input.value=display(input.dataset.cm,unit)});
    labels.forEach(label=>{label.textContent=unit});
    buttons.forEach(button=>{const selected=button.dataset.dimensionUnit===unit;button.classList.toggle('is-selected',selected);button.setAttribute('aria-pressed',selected?'true':'false')});
    if(status)status.textContent='Dimensions shown in '+(unit==='in'?'inches':unit);
  };
  buttons.forEach(button=>button.addEventListener('click',event=>{event.preventDefault();event.stopPropagation();paint(button.dataset.dimensionUnit)}));
  fieldset.closest('form')?.addEventListener('submit',()=>{inputs.forEach(input=>{rememberCm(input);if(input.dataset.cm!=='')input.value=Number(Number(input.dataset.cm).toFixed(2)).toString()})});
}
document.querySelectorAll('.assess-fields').forEach(bindAssessFields);
function closeNoteTips(except){
  document.querySelectorAll('.note-icon-wrap.is-open').forEach(w=>{if(w!==except)w.classList.remove('is-open','is-pinned')});
}
document.addEventListener('pointerover',e=>{
  const wrap=e.target.closest('.note-icon-wrap');
  if(!wrap)return;
  closeNoteTips(wrap);
  wrap.classList.add('is-open');
});
document.addEventListener('pointerout',e=>{
  const wrap=e.target.closest('.note-icon-wrap');
  if(!wrap)return;
  const to=e.relatedTarget instanceof Node?e.relatedTarget:null;
  if(to&&wrap.contains(to))return;
  if(!wrap.classList.contains('is-pinned'))wrap.classList.remove('is-open');
});
document.addEventListener('click',e=>{
  const wrap=e.target.closest('.note-icon-wrap');
  if(wrap){
    closeNoteTips(wrap);
    wrap.classList.add('is-open','is-pinned');
  }else{
    closeNoteTips();
  }
  const edit=e.target.closest('.note-edit');
  if(edit){
    const row=edit.closest('.note-row');
    document.querySelectorAll('.note-row.is-editing').forEach(r=>{if(r!==row)r.classList.remove('is-editing')});
    row?.classList.add('is-editing');
    row?.querySelector('textarea')?.focus();
  }
  if(e.target.closest('.note-cancel')){
    e.preventDefault();
    e.target.closest('.note-row')?.classList.remove('is-editing');
  }
});
document.querySelector('.date-chip.current')?.scrollIntoView({inline:'nearest',block:'nearest',behavior:'instant'});
function noteFilterParts(){
  return {
    timeline:document.querySelector('.timeline'),
    trigger:document.getElementById('note-filter-trigger'),
    popover:document.getElementById('note-filter-popover'),
    input:document.getElementById('note-filter-input'),
    clear:document.getElementById('note-filter-clear'),
    status:document.getElementById('note-filter-status')
  };
}
function paintNoteFilter(){
  const {timeline,trigger,input,clear,status}=noteFilterParts();
  if(!timeline||!trigger||!input||!clear||!status)return;
  const raw=input.value.trim();
  const query=raw.toLocaleLowerCase();
  let matches=0;
  timeline.querySelectorAll('.date-chip[data-note-text]').forEach(chip=>{
    const matched=!query||chip.dataset.noteText.toLocaleLowerCase().includes(query);
    chip.hidden=!matched;
    const column=chip.closest('.pod-day');
    if(column)column.hidden=!matched;
    if(matched)matches++;
  });
  const active=Boolean(query);
  trigger.classList.toggle('is-active',active);
  trigger.setAttribute('aria-pressed',String(active));
  trigger.setAttribute('aria-label',active?'Notes filter active: '+raw:'Filter notes');
  clear.hidden=!active;
  status.textContent=active?matches+' matching date'+(matches===1?'':'s'):'';
  document.querySelectorAll('a[href*="date="]').forEach(link=>{
    const url=new URL(link.getAttribute('href'),location.href);
    if(raw)url.searchParams.set('note_filter',raw);
    else url.searchParams.delete('note_filter');
    link.setAttribute('href',url.search+url.hash);
  });
}
function bindNoteFilter(){
  const {trigger,popover,input,clear}=noteFilterParts();
  if(!trigger||!popover||!input||!clear||trigger.dataset.bound==='1')return;
  trigger.dataset.bound='1';
  trigger.addEventListener('click',()=>{
    const open=popover.hidden;
    popover.hidden=!open;
    trigger.setAttribute('aria-expanded',String(open));
    if(open)input.focus();
  });
  input.addEventListener('input',paintNoteFilter);
  input.addEventListener('search',paintNoteFilter);
  clear.addEventListener('click',()=>{input.value='';paintNoteFilter();input.focus()});
  popover.querySelectorAll('[data-note-filter-preset]').forEach(preset=>preset.addEventListener('click',()=>{input.value=preset.dataset.noteFilterPreset||'';paintNoteFilter();input.focus()}));
  paintNoteFilter();
}
document.addEventListener('click',event=>{
  const {trigger,popover}=noteFilterParts();
  if(!popover||popover.hidden||!trigger)return;
  if(!trigger.contains(event.target)&&!popover.contains(event.target)){
    popover.hidden=true;
    trigger.setAttribute('aria-expanded','false');
  }
});
document.addEventListener('keydown',event=>{
  const {trigger,popover}=noteFilterParts();
  if(event.key!=='Escape'||!popover||popover.hidden||!trigger)return;
  event.preventDefault();
  popover.hidden=true;
  trigger.setAttribute('aria-expanded','false');
  trigger.focus();
});
bindNoteFilter();
function bindAngleSet(set){
  if(set.dataset.bound==='1')return;
  set.dataset.bound='1';
  const figures=[...set.querySelectorAll('.angle-frames figure')];
  const n=figures.length;
  const status=set.querySelector('.angle-status');
  const tabs=[...set.querySelectorAll('.angle-dots [role="tab"]')];
  let i=Math.max(0,figures.findIndex(f=>f.classList.contains('is-current')));
  const mode=()=>set.dataset.mode||'cycle';
  function paint(){
    const column=mode()==='column';
    figures.forEach((fig,idx)=>{
      fig.hidden=!column&&idx!==i;
      fig.classList.toggle('is-current',idx===i);
    });
    tabs.forEach((tab,idx)=>tab.setAttribute('aria-selected',idx===i?'true':'false'));
    if(status&&figures[i]){
      status.textContent=column?(n+' shots'):(n>1?`Shot ${i+1} of ${n}`:'Shot 1');
    }
    const expand=set.querySelector('.angle-expand'), collapse=set.querySelector('.angle-collapse');
    if(expand)expand.hidden=column;
    if(collapse)collapse.hidden=!column;
    set.querySelectorAll('.angle-nav').forEach(btn=>btn.hidden=column||n<2);
    const dots=set.querySelector('.angle-dots');
    if(dots)dots.hidden=column||n<2;
  }
  function go(next){if(!n)return;i=(next+n)%n;paint()}
  set.querySelector('.angle-nav.prev')?.addEventListener('click',()=>go(i-1));
  set.querySelector('.angle-nav.next')?.addEventListener('click',()=>go(i+1));
  set.querySelector('.angle-date-prev')?.addEventListener('click',event=>visitPhotoDate(set,-1,event.currentTarget));
  set.querySelector('.angle-date-next')?.addEventListener('click',event=>visitPhotoDate(set,1,event.currentTarget));
  tabs.forEach(tab=>tab.addEventListener('click',()=>go(Number(tab.dataset.index))));
  set.querySelector('.angle-expand')?.addEventListener('click',()=>{set.dataset.mode='column';paint()});
  set.querySelector('.angle-collapse')?.addEventListener('click',()=>{set.dataset.mode='cycle';paint()});
  set.querySelectorAll('.photo-expand').forEach(btn=>btn.addEventListener('click',e=>{e.stopPropagation();openLightbox(set,Number(btn.dataset.index))}));
  set.querySelector('.angle-frames')?.addEventListener('click',e=>{if(e.target.closest('img'))openLightbox(set,Number(e.target.closest('figure')?.dataset.index||i))});
  set.addEventListener('keydown',e=>{if(document.getElementById('photo-lightbox')?.open)return;if(mode()!=='cycle'||n<2)return;if(e.key==='ArrowLeft'){e.preventDefault();go(i-1)}if(e.key==='ArrowRight'){e.preventDefault();go(i+1)}});
  set._figures=figures;set._go=go;set._index=()=>i;set._setIndex=idx=>{i=idx;paint()};
  paint();
}
document.querySelectorAll('.angle-set').forEach(bindAngleSet);
function photoDatesFor(set){return (set?.dataset.photoDates||'').split(',').filter(Boolean)}
let angleDateFlash=null;
function placeAngleDateFlash(button){
  const tip=angleDateFlash;
  if(!tip||!button)return;
  const box=button.getBoundingClientRect();
  const width=tip.offsetWidth,height=tip.offsetHeight,gap=8;
  let left=tip.dataset.side==='prev'?box.left-width-gap:box.right+gap;
  if(left<8)left=box.right+gap;
  if(left+width>window.innerWidth-8)left=Math.max(8,box.left-width-gap);
  let top=box.top+(box.height-height)/2;
  top=Math.max(8,Math.min(top,window.innerHeight-height-8));
  tip.style.left=left+'px';
  tip.style.top=top+'px';
}
function flashPhotoDate(button,iso){
  angleDateFlash?.remove();
  const tip=document.createElement('p');
  tip.className='angle-date-flash';
  tip.setAttribute('aria-hidden','true');
  tip.textContent=lightboxDateLabel(iso);
  tip.dataset.woundId=button.closest('.wound-card')?.dataset.woundId||'';
  tip.dataset.side=button.classList.contains('angle-date-prev')?'prev':'next';
  tip.addEventListener('animationend',()=>{if(angleDateFlash===tip)angleDateFlash=null;tip.remove()});
  document.body.appendChild(tip);
  angleDateFlash=tip;
  placeAngleDateFlash(button);
}
function retargetAngleDateFlash(){
  const tip=angleDateFlash;
  if(!tip?.isConnected||!tip.dataset.woundId)return;
  const card=document.querySelector(`#date-view .wound-card[data-wound-id="${CSS.escape(tip.dataset.woundId)}"]`);
  const btn=card?.querySelector(tip.dataset.side==='prev'?'.angle-date-prev':'.angle-date-next');
  if(btn)placeAngleDateFlash(btn);
}
let woundScrollPin=null;
function woundCardById(woundId){
  if(!woundId)return null;
  return document.querySelector(`#date-view .wound-card[data-wound-id="${CSS.escape(woundId)}"]`);
}
function clearWoundScrollPin(){
  if(!woundScrollPin)return;
  if(woundScrollPin.timer)clearTimeout(woundScrollPin.timer);
  woundScrollPin.mo?.disconnect();
  woundScrollPin=null;
}
function pinWoundCard(woundId,cardTop){
  if(!woundId||cardTop==null||!Number.isFinite(cardTop))return;
  const card=woundCardById(woundId);
  if(!card)return false;
  const delta=card.getBoundingClientRect().top-cardTop;
  if(Math.abs(delta)>0.5)window.scrollTo(window.scrollX,window.scrollY+delta);
  return true;
}
function focusWoundCard(card){
  if(!card)return;
  if(!card.hasAttribute('tabindex'))card.tabIndex=-1;
  try{card.focus({preventScroll:true});}catch(e){try{card.focus();}catch(err){}}
}
function scheduleWoundScrollPin(woundId,cardTop){
  clearWoundScrollPin();
  if(!woundId||cardTop==null||!Number.isFinite(cardTop))return;
  const run=()=>pinWoundCard(woundId,cardTop);
  run();
  requestAnimationFrame(()=>{
    run();
    requestAnimationFrame(run);
  });
  const root=document.getElementById('date-view');
  const mo=root?new MutationObserver(run):null;
  mo?.observe(root,{subtree:true,childList:true,attributes:true});
  root?.querySelectorAll('img').forEach(img=>{
    if(img.complete)return;
    img.addEventListener('load',run,{once:true});
    img.addEventListener('error',run,{once:true});
  });
  const timer=setTimeout(()=>clearWoundScrollPin(),1800);
  woundScrollPin={mo,timer};
  const card=woundCardById(woundId);
  focusWoundCard(card);
  retargetAngleDateFlash();
  run();
}
function releaseDateViewFocus(view){
  const active=document.activeElement;
  if(active&&view?.contains(active)){
    try{active.blur();}catch(e){}
  }
  const again=document.activeElement;
  if(again&&(again===view||view?.contains(again)||again===document.getElementById('main'))){
    try{again.blur();}catch(e){}
  }
}
function visitPhotoDate(set,delta,button){
  const dates=photoDatesFor(set);if(dates.length<2)return;
  const current=Math.max(0,dates.indexOf(set.dataset.date||''));
  visitPhotoDateTarget(set,dates[(current+delta+dates.length)%dates.length],button);
}
function visitPhotoDateTarget(set,target,button){
  if(!target)return;
  const url=currentPageUrl();url.searchParams.set('date',target);url.hash='';
  const filter=document.getElementById('note-filter-input')?.value.trim()||'';
  if(filter)url.searchParams.set('note_filter',filter);else url.searchParams.delete('note_filter');
  const card=set.closest('.wound-card');
  const scrollWound=card?.dataset.woundId||'';
  const scrollCardTop=card?card.getBoundingClientRect().top:null;
  const keepX=window.scrollX,keepY=window.scrollY;
  if(button&&document.activeElement===button)button.blur();
  if(button)flashPhotoDate(button,target);
  if(window.scrollX!==keepX||window.scrollY!==keepY)window.scrollTo(keepX,keepY);
  loadDate(url.toString(),scrollWound?{scrollWound,scrollCardTop}:{});
}
function markCurrentDate(date){
  document.querySelectorAll('.date-chip').forEach(chip=>{
    let chipDate='';
    try{chipDate=new URL(chip.getAttribute('href'),location.href).searchParams.get('date')||'';}catch(e){}
    const on=chipDate===date;
    chip.classList.toggle('current',on);
    if(on)chip.setAttribute('aria-current','date');
    else chip.removeAttribute('aria-current');
  });
}
function revealCurrentDate(){
  const chip=document.querySelector('.date-chip.current');
  const scroller=chip?.closest('.pod-scroll, .date-row');
  if(!chip||!scroller)return;
  const chipBox=chip.getBoundingClientRect();
  const box=scroller.getBoundingClientRect();
  const pad=12;
  if(chipBox.left<box.left)scroller.scrollLeft-=box.left-chipBox.left+pad;
  else if(chipBox.right>box.right)scroller.scrollLeft+=chipBox.right-box.right+pad;
}
const PATIENT_ID=new URLSearchParams(location.search).get('patient')||'sample-patient';
function currentPageUrl(){
  const here=new URL(location.href);
  if(!here.searchParams.get('patient'))here.searchParams.set('patient',PATIENT_ID);
  if(!here.searchParams.get('view'))here.searchParams.set('view','day');
  if(!here.searchParams.get('library')){
    const selected=document.querySelector('a.library-item[aria-current="page"]');
    const library=selected?new URL(selected.href,location.href).searchParams.get('library'):'';
    if(library)here.searchParams.set('library',library);
  }
  if(!here.searchParams.get('date')){
    const current=document.querySelector('a.date-chip[aria-current="date"]');
    const date=current?new URL(current.href,location.href).searchParams.get('date'):'';
    if(date)here.searchParams.set('date',date);
  }
  return here;
}
function sameLibraryDate(url,here){
  // A URL missing patient/library (e.g. the Home Screen start URL) means the current one.
  return (url.searchParams.get('patient')||here.searchParams.get('patient'))===here.searchParams.get('patient')
    && (url.searchParams.get('library')||here.searchParams.get('library'))===here.searchParams.get('library')
    && (url.searchParams.get('view')||'day')===(here.searchParams.get('view')||'day');
}
let dateLoadController=null,dateLoadSeq=0;
async function loadDate(href,options={}){
  const next=new URL(href,location.href);
  const here=currentPageUrl();
  if(!document.getElementById('date-view')||!sameLibraryDate(next,here)){
    location.assign(next.href);
    return;
  }
  if(!options.force&&next.searchParams.get('date')===here.searchParams.get('date'))return;
  const view=document.getElementById('date-view');
  const seq=++dateLoadSeq;
  dateLoadController?.abort();
  const controller=new AbortController();
  dateLoadController=controller;
  const height=view.getBoundingClientRect().height;
  const restoreFocus=document.activeElement?.matches?.('a.date-chip, .month-nav a, a.timeline-month')||false;
  const keepX=window.scrollX,keepY=window.scrollY;
  if(options.scrollWound)releaseDateViewFocus(view);
  view.classList.add('is-loading');
  view.style.minHeight=Math.max(height,240)+'px';
  view.setAttribute('aria-busy','true');
  view.innerHTML='<div class="date-loading" role="status" aria-live="off"><span class="date-spinner" aria-hidden="true"></span><span>Loading this date</span></div>';
  if(options.scrollWound){
    releaseDateViewFocus(view);
    window.scrollTo(keepX,keepY);
  }
  const pendingDate=next.searchParams.get('date');
  if(pendingDate)markCurrentDate(pendingDate);
  try{
    let doc=null,lastError=null;
    for(let attempt=0;attempt<2&&!doc;attempt++){
      try{
        if(attempt)await new Promise(ok=>setTimeout(ok,400));
        const response=await fetch(next.href,{cache:'no-store',credentials:'same-origin',signal:controller.signal});
        if(!response.ok)throw new Error('Could not load this date ('+response.status+')');
        const parsed=new DOMParser().parseFromString(await response.text(),'text/html');
        if(!parsed.getElementById('date-view')){
          if(parsed.querySelector('input[name="password"]'))throw Object.assign(new Error('Signed out'),{signedOut:true});
          throw new Error('Date view unavailable');
        }
        doc=parsed;
      }catch(error){
        if(error?.name==='AbortError'||error?.signedOut)throw error;
        lastError=error;
      }
    }
    if(!doc)throw lastError||new Error('Could not load this date');
    if(seq!==dateLoadSeq)return;
    const newView=doc.getElementById('date-view');
    const newNotes=doc.getElementById('day-notes-slot');
    const newDialogs=doc.getElementById('library-dialogs');
    const newTimeline=doc.querySelector('.timeline');
    const newSwitch=doc.querySelector('.view-switch');
    if(!newView||!newNotes||!newDialogs||!newTimeline)throw new Error('Date view unavailable');
    const savedFilter=document.getElementById('note-filter-input')?.value??'';
    const savedOpen=document.getElementById('note-filter-popover')?.hidden===false;
    const oldMonth=document.querySelector('.timeline .month-nav strong')?.textContent||'';
    const oldScroller=document.querySelector('.timeline .pod-scroll, .timeline .date-row');
    const scrollLeft=oldScroller?.scrollLeft||0;
    const anchor=document.querySelector('.timeline');
    const anchorTop=anchor?.getBoundingClientRect().top??null;
    const scrollX=window.scrollX,scrollY=window.scrollY;
    document.querySelectorAll('#library-dialogs dialog[open]').forEach(dialog=>dialog.close());
    document.getElementById('day-notes-slot')?.replaceWith(newNotes);
    const liveTimeline=document.querySelector('.timeline');
    liveTimeline?.replaceWith(newTimeline);
    const newMonth=newTimeline.querySelector('.month-nav strong')?.textContent||'';
    if(oldMonth===newMonth){
      const scroller=newTimeline.querySelector('.pod-scroll, .date-row');
      if(scroller)scroller.scrollLeft=scrollLeft;
    }
    const filterInput=document.getElementById('note-filter-input');
    if(filterInput)filterInput.value=savedFilter;
    bindNoteFilter();
    if(savedOpen){
      const popover=document.getElementById('note-filter-popover');
      const trigger=document.getElementById('note-filter-trigger');
      if(popover&&trigger){popover.hidden=false;trigger.setAttribute('aria-expanded','true')}
    }
    view.replaceWith(newView);
    const liveDateView=document.getElementById('date-view');
    liveDateView?.querySelectorAll('.angle-set').forEach(bindAngleSet);
    bindWoundCards(liveDateView||document);
    document.getElementById('library-dialogs')?.replaceWith(newDialogs);
    document.querySelectorAll('#library-dialogs .assess-fields').forEach(bindAssessFields);
    const liveSwitch=document.querySelector('.view-switch');
    if(newSwitch&&liveSwitch){
      const nextLinks=[...newSwitch.querySelectorAll('a')];
      [...liveSwitch.querySelectorAll('a')].forEach((link,index)=>{
        const href=nextLinks[index]?.getAttribute('href');
        if(href)link.setAttribute('href',href);
      });
    }
    paintNoteFilter();
    revealCurrentDate();
    if(options.push!==false)history.pushState({dateView:1},'',next.pathname+next.search+next.hash);
    if(options.scrollWound)releaseDateViewFocus(liveDateView);
    const timelineNow=document.querySelector('.timeline');
    if(anchorTop!==null&&timelineNow)window.scrollTo(scrollX,scrollY+(timelineNow.getBoundingClientRect().top-anchorTop));
    else window.scrollTo(scrollX,scrollY);
    const loaded=next.searchParams.get('date');
    const status=document.getElementById('date-view-status');
    if(status&&loaded){
      const live=status.getAttribute('aria-live');
      status.setAttribute('aria-live','off');
      status.textContent='Showing '+lightboxDateLabel(loaded);
      if(live!==null)status.setAttribute('aria-live',live);
      else status.removeAttribute('aria-live');
    }
    if(options.scrollWound)scheduleWoundScrollPin(options.scrollWound,options.scrollCardTop);
    else if(restoreFocus)document.querySelector('.date-chip.current')?.focus({preventScroll:true});
  }catch(error){
    if(error?.name==='AbortError'||seq!==dateLoadSeq)return;
    rememberDateScroll(next,options);
    location.assign(next.href);
  }
}
const DATE_SCROLL_KEY='postop-date-scroll';
function rememberDateScroll(next,options){
  try{
    sessionStorage.setItem(DATE_SCROLL_KEY,JSON.stringify({
      search:next.search,wound:options.scrollWound||'',cardTop:options.scrollCardTop??null,
      x:window.scrollX,y:window.scrollY,at:Date.now()
    }));
  }catch(e){}
}
function restoreDateScroll(){
  let saved=null;
  try{saved=JSON.parse(sessionStorage.getItem(DATE_SCROLL_KEY)||'null');sessionStorage.removeItem(DATE_SCROLL_KEY);}catch(e){}
  if(!saved||!document.getElementById('date-view'))return;
  if(Date.now()-(saved.at||0)>30*60*1000)return;
  const want=new URLSearchParams(saved.search),have=new URLSearchParams(location.search);
  if(want.get('date')!==have.get('date')||want.get('library')!==have.get('library'))return;
  if('scrollRestoration'in history)history.scrollRestoration='manual';
  if(saved.wound&&woundCardById(saved.wound)){
    const card=woundCardById(saved.wound);
    const top=card.getBoundingClientRect().top+window.scrollY;
    window.scrollTo(saved.x||0,Math.max(0,top-(Number.isFinite(saved.cardTop)?saved.cardTop:120)));
    scheduleWoundScrollPin(saved.wound,card.getBoundingClientRect().top);
  }else window.scrollTo(saved.x||0,saved.y||0);
}
restoreDateScroll();
// Scale changes are local UI state: they never change patient, library, date or wound state.
function setTimelineZoom(timeline,scale){
  const months=scale==='months';
  timeline.querySelector('.timeline-days').hidden=months;
  timeline.querySelector('.timeline-months').hidden=!months;
  timeline.querySelectorAll('[data-timeline-zoom]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.timelineZoom===scale)));
  const title=timeline.querySelector('[data-timeline-title]');
  title.textContent=months?'The long view':title.dataset.dayTitle;
  if(!months)revealCurrentDate();
}
document.addEventListener('click',event=>{
  const zoom=event.target.closest?.('[data-timeline-zoom]');
  if(zoom){
    const timeline=zoom.closest('.timeline');
    if(zoom.dataset.timelineZoom==='months'){
      const year=timeline.querySelector('[data-timeline-title]').dataset.dayTitle.match(/\d{4}/)?.[0];
      timeline.querySelectorAll('[data-timeline-year]').forEach(panel=>panel.hidden=panel.dataset.timelineYear!==year);
    }
    setTimelineZoom(timeline,zoom.dataset.timelineZoom);
    zoom.focus({preventScroll:true});
    return;
  }
  const step=event.target.closest?.('[data-year-step]');
  if(step&&!step.disabled){
    const panel=step.closest('[data-timeline-year]'),timeline=step.closest('.timeline');
    const next=timeline.querySelector('[data-timeline-year="'+(Number(panel.dataset.timelineYear)+Number(step.dataset.yearStep))+'"]');
    if(next){panel.hidden=true;next.hidden=false;const focus=next.querySelector('[data-year-step="'+step.dataset.yearStep+'"]');(focus.disabled?next.querySelector('[data-year-step]:not(:disabled)'):focus)?.focus({preventScroll:true});}
  }
});
document.addEventListener('click',event=>{
  const link=event.target.closest?.('a.date-chip, .month-nav a, a.timeline-month');
  if(!link||event.defaultPrevented||event.button!==0)return;
  if(event.metaKey||event.ctrlKey||event.shiftKey||event.altKey)return;
  if(link.target&&link.target!=='_self')return;
  const url=new URL(link.href,location.href);
  if(!document.getElementById('date-view')||!sameLibraryDate(url,currentPageUrl()))return;
  event.preventDefault();
  if(link.matches('a.timeline-month')){
    setTimelineZoom(link.closest('.timeline'),'days');
    if(url.searchParams.get('date')===currentPageUrl().searchParams.get('date'))document.querySelector('.date-chip.current')?.focus({preventScroll:true});
  }
  loadDate(link.href);
});
if(document.getElementById('date-view')){
  history.replaceState({dateView:1},'',location.href);
  addEventListener('popstate',()=>{
    if(!document.getElementById('date-view'))return;
    loadDate(location.href,{force:true,push:false});
  });
}
const lightbox=document.getElementById('photo-lightbox');
let lbSet=null,lbPhotos=[],lbIndex=0,lbDate='',lbDates=[],lbWoundId='',lbWoundName='',lbWoundDescription='',lbAssessment={};
function lightboxDateLabel(value){
  const date=new Date(`${value}T12:00:00Z`);
  return Number.isNaN(date.valueOf())?value:new Intl.DateTimeFormat(undefined,{weekday:'long',month:'long',day:'numeric',year:'numeric',timeZone:'UTC'}).format(date);
}
function parseAssessment(raw){
  if(!raw)return {};
  if(typeof raw==='object'&&!Array.isArray(raw))return raw;
  try{const data=JSON.parse(raw);return data&&typeof data==='object'&&!Array.isArray(data)?data:{}}catch(e){return {}}
}
function assessmentText(value){return String(value||'').trim()}
function lightboxAssessmentClips(a){
  a=a||{};
  const w=assessmentText(a.width),d=assessmentText(a.depth),l=assessmentText(a.length);
  const sizeSet=!!(w||d||l);
  const part=v=>v||'–';
  const clip=(key,label)=>{const value=assessmentText(a[key]);return {label,value,set:!!value}};
  return [
    {label:'W×D×L',value:sizeSet?`${part(w)} × ${part(d)} × ${part(l)}`:'',set:sizeSet},
    clip('periskin','Periskin'),
    clip('drainage','Drainage'),
    clip('smell','Odor'),
    clip('dressing','Dressing'),
    clip('treatment','Tx'),
  ];
}
function lightboxEsc(value){return String(value).replace(/[&<>"']/g,ch=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]))}
function paintLightboxAssessment(a){
  const host=lightbox?.querySelector('.lightbox-assess');
  if(!host)return;
  const clips=lightboxAssessmentClips(a);
  const any=clips.some(c=>c.set);
  host.className='assess-panel lightbox-assess '+(any?'is-set':'is-empty');
  host.innerHTML=clips.map(c=>`<span class="assess-chip ${c.set?'is-set':'is-empty'}"><small>${lightboxEsc(c.label)}</small>${c.set?`<b>${lightboxEsc(c.value)}</b>`:''}</span>`).join('');
  host.setAttribute('aria-label',`Assessment for ${lbWoundName||'wound'}. `+clips.map(c=>c.set?`${c.label} ${c.value}`:`${c.label} not charted`).join('. '));
}
function photosFromSet(set){
  return [...set.querySelectorAll('.angle-frames figure')].map((fig,i)=>{
    const img=fig.querySelector('img');
    const title=fig.querySelector('strong')?.textContent||`Shot ${i+1}`;
    const note=fig.querySelector('.photo-note')?.textContent||'';
    return {src:img?.currentSrc||img?.src||'',alt:img?.alt||title,title,caption:note||fig.querySelector('small')?.textContent||''};
  });
}
function lightboxPaint(){
  if(!lightbox||!lbPhotos[lbIndex])return;
  const photo=lbPhotos[lbIndex];
  const img=lightbox.querySelector('img');
  img.src=photo.src;
  img.alt=photo.alt;
  lightbox.querySelector('#lightbox-title').textContent=lbWoundName||'Wound photo';
  lightbox.querySelector('#lightbox-date').textContent=lightboxDateLabel(lbDate);
  lightbox.querySelector('#lightbox-wound').textContent=lbWoundDescription||'Wound photo';
  lightbox.querySelector('figcaption strong').textContent=photo.title;
  lightbox.querySelector('figcaption small').textContent=photo.caption||'';
  lightbox.querySelector('.lightbox-status').textContent=lbPhotos.length>1?`Shot ${lbIndex+1} of ${lbPhotos.length} · Previous and next cycle shots.`:'Shot 1';
  const multi=lbPhotos.length>1;
  lightbox.querySelector('.lightbox-prev').hidden=!multi;
  lightbox.querySelector('.lightbox-next').hidden=!multi;
  lightbox.querySelector('.lightbox-date-navigation').hidden=lbDates.length<2;
  paintLightboxAssessment(lbAssessment);
}
function bindLightboxSet(set,index){
  lbSet=set;
  lbWoundId=set.dataset.woundId||lbWoundId;
  lbWoundName=set.dataset.woundName||'Wound photo';
  lbWoundDescription=set.dataset.woundDescription||'';
  lbDate=set.dataset.date||'';
  lbDates=photoDatesFor(set);
  lbAssessment=parseAssessment(set.dataset.assessment);
  lbPhotos=photosFromSet(set);
  lbIndex=Math.max(0,Math.min(Number(index)||0,lbPhotos.length-1));
  if(typeof set._setIndex==='function')set._setIndex(lbIndex);
  lightboxPaint();
}
function openLightbox(set,index){
  bindLightboxSet(set,index);
  if(lightbox&&!lightbox.open)lightbox.showModal();
  lightbox?.querySelector('.lightbox-close')?.focus();
}
function lightboxGo(delta){
  if(!lbPhotos.length)return;
  lbIndex=(lbIndex+delta+lbPhotos.length)%lbPhotos.length;
  if(lbSet&&typeof lbSet._setIndex==='function')lbSet._setIndex(lbIndex);
  lightboxPaint();
}
function findAngleSet(woundId,date){
  if(!woundId||!date)return null;
  return document.querySelector(`.angle-set[data-wound-id="${CSS.escape(woundId)}"][data-date="${CSS.escape(date)}"]`);
}
async function loadLightboxDate(target){
  if(!target||!lbWoundId)return;
  try{
    let existing=findAngleSet(lbWoundId,target);
    if(existing){bindLightboxSet(existing,0);return}
    const here=currentPageUrl();
    if(document.getElementById('date-view')&&here.searchParams.get('date')!==target){
      const url=new URL(here.href);
      url.searchParams.set('date',target);
      url.hash='';
      const filter=document.getElementById('note-filter-input')?.value.trim()||'';
      if(filter)url.searchParams.set('note_filter',filter);else url.searchParams.delete('note_filter');
      await loadDate(url.toString());
      existing=findAngleSet(lbWoundId,target);
      if(existing){bindLightboxSet(existing,0);return}
    }
    const r=await fetch(`index.php?action=snapshot&patient=${encodeURIComponent(PATIENT_ID)}`);
    if(!r.ok)return;
    const data=await r.json();
    let photos=[];
    outer:for(const lib of data.libraries||[]){
      for(const wound of lib.wounds||[]){
        if(String(wound.id||'')!==lbWoundId)continue;
        const shots=wound.updates?.[target]?.photos||[];
        if(!shots.length)continue;
        lbWoundName=wound.name||lbWoundName;
        lbWoundDescription=wound.location||lbWoundDescription;
        lbAssessment=parseAssessment(wound.updates?.[target]?.assessment||{});
        const rev=lib.revision||1;
        photos=shots.map((p,i)=>{
          const title=(p.angle&&p.angle.trim())||`Shot ${i+1}`;
          return {src:`index.php?action=media&patient=${encodeURIComponent(PATIENT_ID)}&id=${encodeURIComponent(p.id)}&v=${rev}`,alt:`${title} of ${wound.name||'wound'}`,title,caption:p.caption||''};
        });
        break outer;
      }
    }
    if(!photos.length)return;
    lbSet=null;
    lbDate=target;
    lbPhotos=photos;
    lbIndex=0;
    lightboxPaint();
  }catch(e){}
}
function shortDateLabel(iso){const m=/^(\d{4})-(\d{2})-(\d{2})$/.exec(iso||'');return m?`${+m[2]}/${+m[3]}/${m[1].slice(2)}`:(iso||'')}
function dateSpanDays(a,b){const p=v=>{const m=/^(\d{4})-(\d{2})-(\d{2})$/.exec(v||'');return m?Date.UTC(+m[1],+m[2]-1,+m[3]):NaN};const n=Math.round((p(b)-p(a))/864e5);return Number.isFinite(n)?n:0}
function closeDateJumps(except){
  document.querySelectorAll('.date-jump-menu:not([hidden])').forEach(menu=>{
    if(except&&menu.parentElement===except)return;
    menu.hidden=true;menu.parentElement.querySelector('.date-jump-toggle')?.setAttribute('aria-expanded','false');
  });
}
function dateJumpContext(el){
  if(el.closest('#photo-lightbox'))return {dates:lbDates,current:lbDate,go:t=>loadLightboxDate(t)};
  const set=el.closest('.angle-set');
  return {dates:photoDatesFor(set),current:set?.dataset.date||'',go:t=>visitPhotoDateTarget(set,t,el.closest('.date-jump')?.querySelector('.date-jump-toggle'))};
}
document.addEventListener('click',e=>{
  const toggle=e.target.closest('.date-jump-toggle');
  if(toggle){
    e.preventDefault();e.stopPropagation();
    const wrap=toggle.closest('.date-jump'),menu=wrap.querySelector('.date-jump-menu');
    const opening=menu.hidden;closeDateJumps(wrap);
    if(opening){
      const {dates,current}=dateJumpContext(toggle);
      const ends={first:dates[0],last:dates[dates.length-1]};
      const span=menu.querySelector('.date-jump-span');if(span){const n=dateSpanDays(ends.first,ends.last);span.textContent=n>0?`${n} day${n===1?'':'s'} apart`:'';span.hidden=!(n>0)}
      menu.querySelectorAll('[data-jump]').forEach(b=>{const t=ends[b.dataset.jump];b.dataset.target=t||'';b.querySelector('small').textContent=shortDateLabel(t);b.setAttribute('aria-current',t===current?'date':'false')});
    }
    menu.hidden=!opening;toggle.setAttribute('aria-expanded',opening?'true':'false');
    return;
  }
  const item=e.target.closest('.date-jump-menu [data-jump]');
  if(item){
    e.preventDefault();e.stopPropagation();
    const target=item.dataset.target,ctx=dateJumpContext(item);
    closeDateJumps();
    if(document.activeElement===item)item.blur();
    if(target&&target!==ctx.current)ctx.go(target);
    return;
  }
  if(!e.target.closest('.date-jump-menu'))closeDateJumps();
},true);
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&document.querySelector('.date-jump-menu:not([hidden])')){e.preventDefault();e.stopPropagation();const t=document.querySelector('.date-jump-menu:not([hidden])').parentElement.querySelector('.date-jump-toggle');closeDateJumps();t?.focus({preventScroll:true})}},true);
function lightboxVisitDate(delta){
  if(lbDates.length<2)return;
  const current=Math.max(0,lbDates.indexOf(lbDate));
  const target=lbDates[(current+delta+lbDates.length)%lbDates.length];
  loadLightboxDate(target);
}
if(lightbox){
  lightbox.querySelector('.lightbox-close')?.addEventListener('click',()=>lightbox.close());
  lightbox.querySelector('.lightbox-prev')?.addEventListener('click',e=>{e.stopPropagation();lightboxGo(-1)});
  lightbox.querySelector('.lightbox-next')?.addEventListener('click',e=>{e.stopPropagation();lightboxGo(1)});
  lightbox.querySelector('.lightbox-date-prev')?.addEventListener('click',e=>{e.preventDefault();e.stopPropagation();lightboxVisitDate(-1)});
  lightbox.querySelector('.lightbox-date-next')?.addEventListener('click',e=>{e.preventDefault();e.stopPropagation();lightboxVisitDate(1)});
  lightbox.querySelector('.lightbox-assess')?.addEventListener('click',e=>{
    if(document.body.dataset.canEdit!=='1')return;
    e.preventDefault();e.stopPropagation();
    if(!lbWoundId)return;
    lightbox.close();
    showModal('update-'+lbWoundId);
  });
  lightbox.addEventListener('click',e=>{if(e.target===lightbox)lightbox.close()});
  function lightboxModifierHeld(e){return !!(e.shiftKey||e.altKey||e.metaKey||e.ctrlKey)}
  function lightboxKeysHint(on){const el=lightbox.querySelector('.lightbox-keys');if(el)el.hidden=!on}
  function onLightboxKeys(e){
    if(!lightbox.open)return;
    lightboxKeysHint(lightboxModifierHeld(e));
    if(e.type!=='keydown')return;
    if(e.key!=='ArrowLeft'&&e.key!=='ArrowRight')return;
    if(e.shiftKey&&!e.altKey&&!e.metaKey&&!e.ctrlKey){
      e.preventDefault();
      lightboxVisitDate(e.key==='ArrowLeft'?-1:1);
      return;
    }
    if(e.shiftKey||e.altKey||e.metaKey||e.ctrlKey||lbPhotos.length<2)return;
    e.preventDefault();
    lightboxGo(e.key==='ArrowLeft'?-1:1);
  }
  document.addEventListener('keydown',onLightboxKeys,true);
  document.addEventListener('keyup',onLightboxKeys,true);
  addEventListener('blur',()=>lightboxKeysHint(false));
  lightbox.addEventListener('close',()=>lightboxKeysHint(false));
}
const network=document.getElementById('network');
if(network){
  network.classList.add('sync-status');
  network.setAttribute('role','button');
  network.setAttribute('tabindex','0');
  network.setAttribute('aria-haspopup','dialog');
  network.setAttribute('aria-label','Explain connection status');
  const networkInfo=document.createElement('dialog');
  networkInfo.className='network-info';
  networkInfo.innerHTML='<button type="button" class="close" aria-label="Close">×</button><h2>Connection status</h2><p><strong>Online</strong> or <strong>Offline</strong> reflects whether this device has an internet connection.</p><p>A reliable connection is needed to load and save photos, unless you previously synced a complete offline copy to this device.</p>';
  document.body.append(networkInfo);
  const openNetworkInfo=()=>networkInfo.showModal();
  network.addEventListener('click',openNetworkInfo);
  network.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();openNetworkInfo()}});
  networkInfo.querySelector('.close')?.addEventListener('click',()=>networkInfo.close());
  networkInfo.addEventListener('click',e=>{if(e.target===networkInfo)networkInfo.close()});
}
function net(){if(!network)return;network.title='App version '+(document.documentElement.dataset.appVersion||'');network.textContent=navigator.onLine?'Online':'Offline';network.classList.toggle('offline',!navigator.onLine)} addEventListener('online',net);addEventListener('offline',net);net();
const APP_VERSION=document.documentElement.dataset.appVersion||'';
if('serviceWorker'in navigator){const hadController=!!navigator.serviceWorker.controller;navigator.serviceWorker.register('index.php?action=service-worker&v='+APP_VERSION,{scope:'./',updateViaCache:'none'}).then(r=>r.update()).catch(()=>{});navigator.serviceWorker.addEventListener('controllerchange',()=>{if(hadController)reloadForNewVersion()});navigator.serviceWorker.addEventListener('message',event=>{const m=event.data||{};if(m.type==='swcv-caches-cleared'&&typeof offlineModeOn==='function'&&offlineModeOn()&&navigator.onLine&&!offlineBusy)offlineAutoUpdate(m.version||APP_VERSION)})}
function reloadForNewVersion(){const key='swcv-reloaded-for';try{if(sessionStorage.getItem(key)===APP_VERSION+'>'+location.href)return;sessionStorage.setItem(key,APP_VERSION+'>'+location.href)}catch(e){}location.replace(location.href)}
async function checkAppVersion(){if(!navigator.onLine)return;try{const r=await fetch('index.php?action=version&t='+Date.now(),{cache:'no-store',credentials:'same-origin'});if(!r.ok)return;const v=(await r.json()).version;if(v&&APP_VERSION&&v!==APP_VERSION){if(offlineModeOn()){offlineAutoUpdate(v);return}const key='swcv-version-reload';let last='';try{last=sessionStorage.getItem(key)||''}catch(e){}if(last===v)return;try{sessionStorage.setItem(key,v)}catch(e){}location.replace(location.href)}}catch(e){}}
addEventListener('pageshow',e=>{if(e.persisted)checkAppVersion()});document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='visible')checkAppVersion()});checkAppVersion();
const DB='skin-wound-viewer',CACHE='swcv-patient-'+PATIENT_ID;
function db(){return new Promise((ok,no)=>{const r=indexedDB.open(DB,1);r.onupgradeneeded=()=>{const d=r.result;if(!d.objectStoreNames.contains('meta'))d.createObjectStore('meta');if(!d.objectStoreNames.contains('outbox'))d.createObjectStore('outbox',{keyPath:'id'})};r.onsuccess=()=>ok(r.result);r.onerror=()=>no(r.error)})}
async function metaPut(k,v){const d=await db();return new Promise((ok,no)=>{const t=d.transaction('meta','readwrite');t.objectStore('meta').put(v,k);t.oncomplete=ok;t.onerror=()=>no(t.error)})}
async function metaGet(k){const d=await db();return new Promise((ok,no)=>{const r=d.transaction('meta').objectStore('meta').get(k);r.onsuccess=()=>ok(r.result);r.onerror=()=>no(r.error)})}
async function describeOfflineCopy(){if(!network||navigator.onLine)return;const copy=await metaGet(PATIENT_ID).catch(()=>null);if(copy?.complete)network.textContent='Offline · copy from '+new Date(copy.at).toLocaleString()}
addEventListener('offline',describeOfflineCopy);describeOfflineCopy();
const pwaActions=document.getElementById('pwa-actions'),pwaInstall=document.getElementById('pwa-install'),pwaOpen=document.getElementById('pwa-open'),pwaUninstall=document.getElementById('pwa-uninstall'),pwaStatus=document.getElementById('pwa-status'),pwaInstallHelp=document.getElementById('pwa-install-help'),pwaInstallHelpTitle=document.getElementById('pwa-install-help-title'),pwaInstallHelpCopy=document.getElementById('pwa-install-help-copy'),pwaUninstallConfirm=document.getElementById('pwa-uninstall-confirm'),pwaUninstallCopy=document.getElementById('pwa-uninstall-copy'),pwaUninstallConfirmButton=document.getElementById('pwa-uninstall-confirm-button');
let deferredInstallPrompt=null,pwaInstallation='unknown',pwaDetectionRun=0;
const pwaStandalone=()=>['standalone','minimal-ui','window-controls-overlay'].some(mode=>matchMedia(`(display-mode: ${mode})`).matches)||navigator.standalone===true;
const pwaUserAgent=navigator.userAgent,pwaPlatform=navigator.userAgentData?.platform||navigator.platform||'';
const pwaAppName=pwaActions?.dataset.appName||'this app';
const pwaAppleMobile=/iPad|iPhone|iPod/.test(pwaUserAgent)||(pwaPlatform==='MacIntel'&&navigator.maxTouchPoints>1);
const pwaMac=!pwaAppleMobile&&(/Mac/.test(pwaPlatform)||/Macintosh/.test(pwaUserAgent));
const pwaAndroid=/Android/.test(pwaUserAgent),pwaWindows=/Windows|Win32|Win64/.test(pwaPlatform+' '+pwaUserAgent);
const pwaSafari=/Safari/.test(pwaUserAgent)&&!/Chrome|Chromium|CriOS|FxiOS|EdgiOS|EdgA|Edg|OPR|Android/.test(pwaUserAgent);
const pwaChromium=/Chrome|Chromium|CriOS|EdgiOS|EdgA|Edg|OPR/.test(pwaUserAgent);
function renderPwaControls(){
  if(!pwaActions||!pwaInstall||!pwaOpen||!pwaUninstall)return;
  const state=pwaStandalone()?'running':pwaInstallation;
  pwaActions.hidden=false;
  pwaInstall.hidden=state!=='unknown';
  pwaOpen.hidden=state!=='detected';
  pwaUninstall.hidden=state==='unknown';
}
async function detectPwaInstallation(){
  const run=++pwaDetectionRun;
  if(pwaStandalone()){pwaInstallation='running';renderPwaControls();return}
  if(typeof navigator.getInstalledRelatedApps!=='function'){pwaInstallation='unknown';renderPwaControls();return}
  try{
    const apps=await navigator.getInstalledRelatedApps();
    if(run!==pwaDetectionRun)return;
    pwaInstallation=apps.some(app=>app.platform==='webapp')?'detected':'unknown';
  }catch{if(run!==pwaDetectionRun)return;pwaInstallation='unknown'}
  if(pwaInstallation==='detected')deferredInstallPrompt=null;
  renderPwaControls();
}
function pwaHelpCopy(kind){
  if(kind==='open'){
    if(pwaAppleMobile)return 'Open the installed app using its Home Screen icon. This browser tab cannot force the installed app to launch.';
    if(pwaMac&&pwaSafari)return 'Open the installed app from the Dock, your Applications folder, or Spotlight. Safari does not let this page launch it directly.';
    if(pwaMac)return 'Open the installed app from the Dock, Applications, Spotlight, or your browser’s app list. This page cannot force the installed app to launch.';
    if(pwaAndroid)return 'Open the installed app from your Home Screen or app drawer. This browser tab cannot force it to launch.';
    if(pwaWindows)return 'Open the installed app from the Start menu, taskbar, desktop, or your browser’s app list. This page cannot force it to launch.';
    return 'Open the installed app from your device’s app launcher or your browser’s app list. This page cannot force it to launch.';
  }
  if(pwaAppleMobile&&pwaSafari)return 'If you already installed this app, open it using its Home Screen icon. To install it, tap Share → Add to Home Screen.';
  if(pwaAppleMobile)return 'If you already installed this app, open it using its Home Screen icon. To install it, open this page in Safari, then tap Share → Add to Home Screen.';
  if(pwaMac&&pwaSafari)return 'If you already installed this app, open it from the Dock, Applications, or Spotlight. To install it in Safari, choose File → Add to Dock.';
  if(pwaMac&&pwaChromium)return 'If you already installed this app, open it from the Dock, Applications, Spotlight, or your browser’s app list. To install it, use the install icon in the address bar or the browser menu.';
  if(pwaAndroid)return 'If you already installed this app, open it from your Home Screen or app drawer. To install it, use your browser’s Install app or Add to Home screen command.';
  if(pwaWindows)return 'If you already installed this app, open it from the Start menu or your browser’s app list. To install it, use the install icon in the address bar or the browser menu.';
  return 'If you already installed this app, open it from your device’s app launcher. To install it, use your browser’s Install app or Add to Home Screen command.';
}
function pwaRemovalCopy(){
  if(pwaAppleMobile)return 'Touch and hold the app’s Home Screen icon, tap Remove App, then confirm removal.';
  if(pwaMac&&pwaSafari)return 'In Finder, open your home folder, open Applications, then drag this web app to the Bin.';
  if(pwaChromium&&!pwaAndroid)return 'Open the installed app, choose its More menu, then Uninstall Wound Viewer and Remove. You can also manage it from chrome://apps.';
  if(pwaAndroid)return 'Touch and hold the app icon, open App info if shown, then choose Uninstall or Remove.';
  if(pwaWindows)return 'Open the installed app and use its app menu to uninstall it, or remove it from Windows Settings → Apps.';
  return 'Remove the app using your device’s app launcher or your browser’s app-management screen.';
}
function renderPwaHelpCopy(copy){
  if(!pwaInstallHelpCopy)return;
  const marker='Spotlight',index=copy.indexOf(marker);
  pwaInstallHelpCopy.replaceChildren();
  if(index<0){pwaInstallHelpCopy.textContent=copy;return}
  pwaInstallHelpCopy.append(document.createTextNode(copy.slice(0,index)));
  const wrap=document.createElement('span'),trigger=document.createElement('button'),popover=document.createElement('span');
  wrap.className='pwa-spotlight';trigger.type='button';trigger.className='pwa-spotlight-trigger';trigger.textContent=marker;trigger.setAttribute('aria-expanded','false');trigger.setAttribute('aria-haspopup','true');trigger.setAttribute('aria-controls','pwa-spotlight-popover');trigger.setAttribute('aria-label','Explain how to open Spotlight');
  popover.id='pwa-spotlight-popover';popover.className='pwa-spotlight-popover';popover.hidden=true;popover.setAttribute('role','tooltip');
  const command=document.createElement('kbd'),space=document.createElement('kbd'),name=document.createElement('strong');command.textContent='Cmd';space.textContent='Space';name.textContent=pwaAppName;
  popover.append('Press ',command,' + ',space,', then search for “',name,'”.');
  const close=()=>{popover.hidden=true;trigger.setAttribute('aria-expanded','false')};
  trigger.addEventListener('click',()=>{const opening=popover.hidden;popover.hidden=!opening;trigger.setAttribute('aria-expanded',String(opening))});
  trigger.addEventListener('keydown',event=>{if(event.key==='Escape'&&!popover.hidden){event.preventDefault();event.stopPropagation();close();trigger.focus()}});
  wrap.append(trigger,popover);pwaInstallHelpCopy.append(wrap,document.createTextNode(copy.slice(index+marker.length)));
}
function showPwaHelp(kind){
  if(!pwaInstallHelp||!pwaInstallHelpCopy)return;
  if(pwaInstallHelpTitle)pwaInstallHelpTitle.textContent=kind==='open'?'Open the installed app':'Install or open this app';
  renderPwaHelpCopy(pwaHelpCopy(kind));
  pwaInstallHelp.showModal();
}
pwaInstallHelp?.addEventListener('click',event=>{const wrap=event.target.closest?.('.pwa-spotlight');if(wrap)return;const trigger=pwaInstallHelp.querySelector('.pwa-spotlight-trigger'),popover=pwaInstallHelp.querySelector('.pwa-spotlight-popover');if(trigger&&popover){popover.hidden=true;trigger.setAttribute('aria-expanded','false')}});
addEventListener('beforeinstallprompt',event=>{event.preventDefault();if(pwaStandalone()||pwaInstallation==='detected'){deferredInstallPrompt=null;return}deferredInstallPrompt=event;renderPwaControls()});
addEventListener('appinstalled',()=>{++pwaDetectionRun;deferredInstallPrompt=null;pwaInstallation=pwaStandalone()?'running':'detected';pwaStatus&&(pwaStatus.textContent='App installed.');renderPwaControls()});
pwaInstall?.addEventListener('click',async()=>{
  if(pwaInstallation==='unknown'&&deferredInstallPrompt){
    const prompt=deferredInstallPrompt;deferredInstallPrompt=null;await prompt.prompt();const choice=await prompt.userChoice;
    pwaStatus&&(pwaStatus.textContent=choice.outcome==='accepted'?'Installation accepted.':'Installation dismissed.');renderPwaControls();return;
  }
  showPwaHelp('install');
});
pwaOpen?.addEventListener('click',()=>showPwaHelp('open'));
pwaUninstall?.addEventListener('click',()=>{if(pwaUninstallCopy)pwaUninstallCopy.textContent=pwaRemovalCopy();if(pwaUninstallConfirmButton)pwaUninstallConfirmButton.textContent=pwaStandalone()?'Close after removing':'I removed it';pwaUninstallConfirm?.showModal()});
pwaUninstallConfirmButton?.addEventListener('click',()=>{
  pwaUninstallConfirm?.close();
  if(pwaStandalone()){pwaStatus&&(pwaStatus.textContent='Close this installed app after removing it from the device.');return}
  ++pwaDetectionRun;deferredInstallPrompt=null;pwaInstallation='unknown';pwaStatus&&(pwaStatus.textContent='Installation status is unknown.');renderPwaControls();
});
addEventListener('visibilitychange',()=>{if(!document.hidden)detectPwaInstallation()});
renderPwaControls();detectPwaInstallation();
const pwaCacheBtn=document.getElementById('pwa-cache'),pwaCacheDialog=document.getElementById('pwa-cache-dialog');
function pwaCacheEnv(){
  const ua=pwaUserAgent;
  if(pwaAppleMobile)return pwaStandalone()?'ios-pwa':'ios-safari';
  if(pwaAndroid)return 'android-chrome';
  if(/Firefox|FxiOS/.test(ua))return 'firefox';
  if(pwaMac)return pwaSafari?'mac-safari':(pwaChromium?'mac-chrome':'');
  if(pwaWindows)return /Edg\//.test(ua)?'win-edge':(pwaChromium?'win-chrome':'');
  return '';
}
async function pwaCacheInfo(){
  if(!('caches'in window))return null;
  let best=null;
  for(const key of await caches.keys()){
    if(!key.startsWith('swcv-shell-'))continue;
    const hit=await (await caches.open(key)).match('./__swcv-cache-meta');
    if(!hit){best=best||{version:key.slice(11),cachedAt:null};continue}
    try{const m=await hit.json();if(!best||!best.cachedAt||m.cachedAt>best.cachedAt)best=m}catch(e){}
  }
  return best;
}
async function openPwaCacheDialog(){
  if(!pwaCacheDialog)return;
  const env=pwaCacheEnv();
  pwaCacheDialog.querySelectorAll('.cache-help').forEach(d=>{const on=d.dataset.env===env;d.classList.toggle('is-detected',on);d.open=on;d.querySelector('.cache-detected').hidden=!on});
  const dateEl=document.getElementById('pwa-cache-date'),note=document.getElementById('pwa-cache-note');
  dateEl.textContent='Checking…';note.textContent='';
  pwaCacheDialog.showModal();
  try{
    const info=await pwaCacheInfo();
    if(!info){dateEl.textContent='No cache';note.textContent='caches' in window?'No app cache is stored on this device yet.':'This browser does not expose the app cache here.';return}
    dateEl.textContent=info.cachedAt?new Date(info.cachedAt).toLocaleString(undefined,{dateStyle:'medium',timeStyle:'short'}):'Unknown (cached before tracking)';
    note.textContent=info.version===APP_VERSION?'The cache matches the running version.':`Cached version ${info.version} differs from the running version; it refreshes on the next reload.`;
  }catch(e){dateEl.textContent='No cache'}
}
pwaCacheBtn?.addEventListener('click',openPwaCacheDialog);
pwaCacheDialog?.addEventListener('click',e=>{if(e.target===pwaCacheDialog)pwaCacheDialog.close()});
document.getElementById('pwa-cache-clear')?.addEventListener('click',async()=>{
  if(!confirm('Clear the app cache on this device and reload? Synced offline patient copies and your sign-in are kept.'))return;
  try{
    if('caches'in window)for(const k of await caches.keys())if(k.startsWith('swcv-shell-'))await caches.delete(k);
    if(navigator.serviceWorker)for(const r of await navigator.serviceWorker.getRegistrations())await r.unregister();
  }catch(e){}
  try{sessionStorage.clear()}catch(e){}
  location.reload();
});

const syncBtn=document.getElementById('syncButton'),syncInfo=document.getElementById('syncInfo');
function syncUtilityTray(){
  if(!syncBtn||!syncInfo)return null;
  let tray=document.getElementById('sync-utility-tray');
  if(!tray){tray=document.createElement('div');tray.id='sync-utility-tray';tray.className='sync-utility-tray';syncBtn.before(tray)}
  return tray;
}
const syncTray=syncUtilityTray();
if(syncTray){if(network)syncTray.append(network);if(pwaActions)syncTray.append(pwaActions)}
function clearCopyButton(){
  if(!syncBtn)return null;
  let frame=syncBtn.closest('.sync-card-frame');
  if(!frame){frame=document.createElement('div');frame.className='sync-card-frame';syncBtn.before(frame);frame.append(syncBtn)}
  let panel=document.getElementById('sync-device-panel');
  if(!panel){panel=document.createElement('section');panel.id='sync-device-panel';panel.className='sync-device-panel';frame.before(panel);if(syncTray)panel.append(syncTray);panel.append(frame);if(syncInfo)panel.append(syncInfo)}
  let button=frame.querySelector('.sync-clear');
  if(!button){button=document.createElement('button');button.type='button';button.className='sync-clear';button.setAttribute('aria-label','Remove device copy');button.setAttribute('title','Remove device copy');button.textContent='×';button.addEventListener('click',clearCopy);frame.append(button)}
  return button;
}
async function refreshSync(){if(!syncBtn)return;const clear=clearCopyButton();const m=await metaGet(PATIENT_ID).catch(()=>null);if(m?.complete){syncBtn.querySelector('strong').textContent='Available offline';syncBtn.querySelector('span').innerHTML='Updated '+new Date(m.at).toLocaleString()+' · <b>Update offline copy</b>';syncInfo.textContent='';if(clear)clear.hidden=false}else if(clear)clear.hidden=true}
async function clearCopy(){if(!confirm('Remove this patient’s offline copy and pending changes from this device? Server records will remain.'))return;await caches.delete(CACHE);const d=await db();await new Promise(ok=>{const t=d.transaction(['meta','outbox'],'readwrite');t.objectStore('meta').delete(PATIENT_ID);t.objectStore('outbox').clear();t.oncomplete=ok});location.reload()}
async function syncAll(){
  if(!confirm('Privacy notice: all wound records and full-size photos will be stored in this browser on this device. Browser storage is not encrypted and may be evicted. Do not continue on a shared or public device. Continue?'))return;
  syncBtn.disabled=true;
  try{
    if(navigator.storage?.persist)await navigator.storage.persist();
    await flushOutbox();
    const manifest=await fillFetch(`index.php?action=sync-manifest&patient=${encodeURIComponent(PATIENT_ID)}`).then(response=>{if(!response.ok)throw Error('Manifest unavailable');return response.json()});
    if(navigator.storage?.estimate){const estimate=await navigator.storage.estimate();if(estimate.quota-estimate.usage<manifest.total_bytes)throw Error('Not enough browser storage for this copy.')}
    const cache=await caches.open(CACHE);
    for(const request of await cache.keys())await cache.delete(request);
    let done=0,bytes=0;
    syncInfo.textContent=`Preparing ${manifest.photo_count} photos for offline use…`;
    const snapshot=await fillFetch(manifest.snapshot_url);
    rejectIfNotReal(snapshot,manifest.snapshot_url,'data');
    const data=await snapshot.clone().json();
    await cache.put(manifest.snapshot_url,snapshot);
    const today=new Date().toISOString().slice(0,10);
    for(const library of data.libraries){
      let day=new Date(library.start_date+'T12:00:00');
      while(day<=new Date()){
        const date=day.toISOString().slice(0,10);
        const url=`index.php?patient=${encodeURIComponent(PATIENT_ID)}&library=${encodeURIComponent(library.id)}&date=${date}&view=day`;
        const page=await fillFetch(url);
        rejectIfNotReal(page,url,'page');
        await cache.put(url,page);
        day.setDate(day.getDate()+1);
      }
      const galleryUrl=`index.php?patient=${encodeURIComponent(PATIENT_ID)}&library=${encodeURIComponent(library.id)}&date=${today}&view=gallery`;
      const gallery=await fillFetch(galleryUrl);
      rejectIfNotReal(gallery,galleryUrl,'page');
      await cache.put(galleryUrl,gallery);
    }
    for(const media of manifest.media){
      const response=await fillFetch(media.url);
      rejectIfNotReal(response,media.url,'photo');
      await cache.put(media.url,response.clone());
      done++;bytes+=media.bytes;
      syncInfo.textContent=`Syncing ${done} / ${manifest.photo_count} photos · ${(bytes/1024).toFixed(1)} KB`;
      await metaPut(PATIENT_ID,{complete:false,done,total:manifest.photo_count});
    }
    await metaPut(PATIENT_ID,{complete:true,at:Date.now(),revision:manifest.revision});
    syncInfo.textContent='Offline copy complete.';
    await refreshSync();
  }catch(error){
    syncInfo.textContent='Sync incomplete: '+error.message;
    await metaPut(PATIENT_ID,{complete:false,at:Date.now()}).catch(()=>{});
  }finally{syncBtn.disabled=false}
}
if(syncBtn)syncBtn.onclick=syncAll;refreshSync();
const pendingBtn=document.getElementById('reviewPending');
async function outboxAll(){const d=await db();return new Promise((ok,no)=>{const r=d.transaction('outbox').objectStore('outbox').getAll();r.onsuccess=()=>ok(r.result);r.onerror=()=>no(r.error)})}
async function flushOutbox(){
  const q=await outboxAll().catch(()=>[]);
  if(!q.length)return {flushed:0,remaining:0,stopped:false,conflict:false};
  if(!navigator.onLine)return {flushed:0,remaining:q.length,stopped:true,conflict:false};
  const d=await db();
  let flushed=0;
  for(const item of q){
    const fd=new FormData();
    for(const [k,v] of item.fields)fd.append(k,v);
    for(const [k,v] of item.files)fd.append(k,v,v.name);
    const r=await fetch('index.php',{method:'POST',body:fd,redirect:'manual'});
    if(r.status===409)return {flushed,remaining:(await outboxAll().catch(()=>[])).length,stopped:true,conflict:true};
    if(!r.ok&&r.type!=='opaqueredirect')return {flushed,remaining:(await outboxAll().catch(()=>[])).length,stopped:true,conflict:false};
    await new Promise(ok=>{const t=d.transaction('outbox','readwrite');t.objectStore('outbox').delete(item.id);t.oncomplete=ok});
    flushed++;
  }
  if(typeof pendingStatus==='function')await pendingStatus();
  return {flushed,remaining:0,stopped:false,conflict:false};
}
async function pendingStatus(){if(!pendingBtn)return;const q=await outboxAll().catch(()=>[]);pendingBtn.hidden=!q.length;pendingBtn.textContent=`Review and sync ${q.length} change${q.length===1?'':'s'}`;if(q.length){network.textContent='Pending changes';network.classList.add('offline')}}
async function stage(form){const fd=new FormData(form),fields=[],files=[];for(const [k,v] of fd){if(v instanceof File&&v.size)files.push([k,v]);else fields.push([k,String(v)])}fields.push(['expected_revision',document.documentElement.dataset.revision]);const item={id:crypto.randomUUID(),created_at:Date.now(),fields,files};const d=await db();await new Promise((ok,no)=>{const t=d.transaction('outbox','readwrite');t.objectStore('outbox').add(item);t.oncomplete=ok;t.onerror=()=>no(t.error)});form.closest('dialog')?.close();await pendingStatus();alert('Pending sync — this change is stored on this device, not yet saved on the server.')}
document.addEventListener('submit',e=>{const form=e.target;if(form instanceof HTMLFormElement&&form.querySelector('[name=op]')?.value==='logout'&&!form.dataset.confirmed){e.preventDefault();outboxAll().catch(()=>[]).then(q=>{if(!q.length||confirm(`${q.length} pending change${q.length===1?' is':'s are'} only on this device and will be deleted when you log out. Log out anyway?`)){form.dataset.confirmed='1';form.submit()}});return}if((!navigator.onLine||offlineModeOn())&&form instanceof HTMLFormElement&&(form.method||'').toLowerCase()==='post'&&form.querySelector('[name=op]')?.value!=='logout'){e.preventDefault();stage(form).catch(x=>alert('Could not stage this change: '+x.message))}});
if(pendingBtn)pendingBtn.onclick=async()=>{if(offlineModeOn()){alert('Offline mode is on. Turn it off while you have internet, then sync your pending changes.');return}const q=await outboxAll();if(!q.length)return;if(!confirm(`Review complete. Sync ${q.length} pending change(s) to the server now? Replay stops on a conflict.`))return;const result=await flushOutbox();if(result.conflict)alert('Conflict detected. Pending changes were preserved. Reload the server version or retry after review.');else if(result.stopped)alert('Sync stopped. Pending changes were preserved.');await pendingStatus();if(!(await outboxAll()).length)location.reload()};pendingStatus();
/* Offline mode: save everything to this device, then answer every same-origin request from Cache Storage. */
const OFFLINE_SHELL='swcv-offline-shell',OFFLINE_STATE='swcv-offline-state',OFFLINE_FLAG='./__swcv-offline-mode',OFFLINE_LS='swcv-offline-mode';
const offlineDialog=document.getElementById('offline-dialog'),offlineInfoDialog=document.getElementById('offline-info');
let offlinePlan=null,offlineBusy=false,offlineProgressLabel='';
function offlineState(){try{return JSON.parse(localStorage.getItem('swcv-offline-mode')||'null')||{on:false}}catch(e){return{on:false}}}
function offlineModeOn(){return !!offlineState().on}
function fillFetch(url,init){return fetch(url,Object.assign({credentials:'same-origin',cache:'no-store'},init||{},{headers:{'X-SWCV-Fill':'1'}}))}
function isRealCacheableResponse(r,url){
  if(!r||!r.ok)return false;
  if(r.type==='opaque'||r.type==='opaqueredirect'||r.type==='error')return false;
  if(r.redirected){try{const want=new URL(url,location.href),got=new URL(r.url);if(want.origin!==got.origin||want.pathname!==got.pathname)return false}catch(e){return false}}
  const mark=r.headers.get('X-SWCV-Offline')||'';
  if(mark==='miss'||mark==='placeholder'||mark==='fallback')return false;
  return true;
}
function rejectIfNotReal(r,url,kind){
  if(!isRealCacheableResponse(r,url)){
    if(!r)throw Error('Empty response');
    if(r.type==='opaque'||r.type==='opaqueredirect'||r.type==='error')throw Error('Not a real response');
    if(r.redirected)throw Error('Redirected to a fallback');
    if(r.headers.get('X-SWCV-Offline'))throw Error('Offline placeholder, not a real copy');
    throw Error('HTTP '+(r.status||0));
  }
  const ct=r.headers.get('Content-Type')||'';
  if(kind&&kind!=='page'&&/text\/html/i.test(ct))throw Error('Fallback HTML instead of the asset');
  return r;
}
function fmtBytes(n){n=Number(n)||0;if(n<1048576)return Math.max(0,Math.round(n/1024))+' KB';if(n<1073741824)return (n/1048576).toFixed(n<10485760?1:0)+' MB';return (n/1073741824).toFixed(2)+' GB'}
const offlineAbs=u=>new URL(u,location.href).href;
async function offlineSwPost(msg){if(!navigator.serviceWorker)return;try{const reg=await navigator.serviceWorker.getRegistration();new Set([navigator.serviceWorker.controller,reg?.active,reg?.waiting,reg?.installing].filter(Boolean)).forEach(w=>{try{w.postMessage(msg)}catch(e){}})}catch(e){}}
async function writeOfflineState(state){
  try{localStorage.setItem(OFFLINE_LS,JSON.stringify(state))}catch(e){}
  if('caches'in window){try{await (await caches.open(OFFLINE_STATE)).put(OFFLINE_FLAG,new Response(JSON.stringify(state),{headers:{'Content-Type':'application/json'}}))}catch(e){}}
  await offlineSwPost({type:'swcv-offline-mode',on:!!state.on});
  renderOffline();
}
async function clearIdbCachedData(){
  const d=await db();
  await new Promise((ok,no)=>{const t=d.transaction('meta','readwrite');t.objectStore('meta').clear();t.oncomplete=ok;t.onerror=()=>no(t.error)});
}
async function invalidateAppCaches(){
  if('caches'in window){for(const k of await caches.keys())if(k.startsWith('swcv-'))await caches.delete(k)}
  await clearIdbCachedData();
  await offlineSwPost({type:'swcv-offline-reindex'});
}
async function prepareFreshOfflineCopy(){
  await flushOutbox();
  await invalidateAppCaches();
}
function renderOffline(){
  const st=offlineState(),on=!!st.on;
  document.querySelectorAll('[data-offline-toggle]').forEach(btn=>{
    btn.setAttribute('aria-pressed',on?'true':'false');btn.classList.toggle('is-on',on);btn.classList.toggle('is-busy',offlineBusy);btn.disabled=offlineBusy;
    const chip=btn.querySelector('[data-offline-chip]');if(chip)chip.textContent=offlineBusy?(offlineProgressLabel||'Saving…'):(on?'On':'Off');
    btn.title=on?`Offline mode is on${st.at?' · saved '+new Date(st.at).toLocaleString():''}. Click to turn off.`:'Offline mode is off. Click to save everything to this device and turn it on.';
  });
  const fact=k=>document.querySelector(`[data-offline-fact="${k}"]`);
  const set=(k,v)=>{const el=fact(k);if(el)el.textContent=v};
  set('status',offlineBusy?'Saving…':(on?'On: every request is answered from this device':'Off'));
  set('at',st.at?new Date(st.at).toLocaleString(undefined,{dateStyle:'medium',timeStyle:'short'}):'Never');
  set('items',String(st.items||0)+(st.failed?` (${st.failed} failed)`:''));
  set('bytes',fmtBytes(st.bytes||0));
  set('patients',(st.patientNames&&st.patientNames.length)?st.patientNames.join(', '):'None');
  if(st.note)set('note',st.note);
  const upd=document.querySelector('[data-offline-update]');if(upd){upd.hidden=!st.at;upd.disabled=offlineBusy}
}
async function loadOfflinePlan(){const r=await fillFetch('index.php?action=offline-plan&v='+APP_VERSION);if(!r.ok)throw Error(r.status===401?'Sign in again while you are online, then try again.':`Could not read what to save (HTTP ${r.status}).`);return r.json()}
async function offlineCachedUrls(){const set=new Set();if(!('caches'in window))return set;for(const name of await caches.keys()){if(name!==OFFLINE_SHELL&&!name.startsWith('swcv-patient-'))continue;for(const req of await (await caches.open(name)).keys())set.add(req.url)}return set}
function offlineItems(plan,ids){
  const items=[];
  for(const u of plan.shell)items.push({url:u,cache:OFFLINE_SHELL,kind:u==='index.php'?'page':'app',bytes:u==='index.php'?plan.page_bytes_estimate:6000,harvest:u==='index.php',alias:u==='index.php'?[offlineAbs('./')]:[]});
  for(const p of plan.patients){
    if(!ids.includes(p.id))continue;const cache='swcv-patient-'+p.id;
    items.push({url:p.snapshot_url,cache,kind:'data',bytes:40000,patient:p.id});
    p.pages.forEach((u,i)=>items.push({url:u,cache,kind:'page',bytes:plan.page_bytes_estimate,patient:p.id,harvest:i===0}));
    for(const m of p.media)items.push({url:m.url,cache,kind:'photo',bytes:m.bytes||0,patient:p.id});
  }
  return items;
}
async function offlineEstimate(plan,ids){
  const have=await offlineCachedUrls(),items=offlineItems(plan,ids);let total=0,fresh=0;
  for(const it of items){total+=it.bytes;if(!(it.kind==='photo'&&have.has(offlineAbs(it.url))))fresh+=it.bytes}
  total+=plan.asset_bytes_estimate||0;fresh+=plan.asset_bytes_estimate||0;
  let free=null;if(navigator.storage?.estimate){try{const e=await navigator.storage.estimate();if(e.quota)free=Math.max(0,e.quota-(e.usage||0))}catch(e){}}
  return{items:items.length,total,fresh,free};
}
const OFFLINE_LARGE=300*1048576;
function selectedOfflineIds(){return [...document.querySelectorAll('#offline-patients input[type=checkbox]:checked')].map(i=>i.value)}
async function updateOfflineEstimate(){
  const est=document.getElementById('offline-estimate'),warn=document.getElementById('offline-warning'),start=document.getElementById('offline-start');
  if(!offlinePlan||!est)return;const ids=selectedOfflineIds();
  if(!ids.length){est.textContent='Select at least one patient.';warn.hidden=true;start.disabled=true;return}
  const e=await offlineEstimate(offlinePlan,ids);
  est.textContent=`${e.items} items · about ${fmtBytes(e.total)}`+(e.fresh<e.total?` (${fmtBytes(e.fresh)} still to download)`:'')+(e.free!==null?` · ${fmtBytes(e.free)} free in this browser`:'');
  let msg='';
  if(e.free!==null&&e.fresh>e.free)msg=`This needs more space than the browser allows here (${fmtBytes(e.fresh)} needed, ${fmtBytes(e.free)} free). Choose fewer patients.`;
  else if(e.free!==null&&e.fresh>e.free*0.8)msg='This will use most of the browser storage on this device. The browser may refuse part of it.';
  else if(e.fresh>OFFLINE_LARGE)msg=`That is a large download (${fmtBytes(e.fresh)}). Stay on a good connection and keep this screen open until it finishes.`;
  warn.textContent=msg;warn.hidden=!msg;
  start.disabled=offlineBusy||(e.free!==null&&e.fresh>e.free);
}
async function openOfflineDialog(){
  if(!offlineDialog)return;
  const list=document.getElementById('offline-patients'),txt=document.getElementById('offline-progress-text'),prog=document.getElementById('offline-progress'),fails=document.getElementById('offline-failures');
  if(!offlineBusy){txt.textContent='';prog.hidden=true;fails.hidden=true}
  if(!offlineDialog.open)offlineDialog.showModal();
  if(offlineBusy)return;
  if(!navigator.onLine){list.innerHTML='<p class="offline-warn">You are offline. Turn this on while you still have internet.</p>';document.getElementById('offline-start').disabled=true;return}
  list.innerHTML='<p class="muted tiny">Checking what needs saving…</p>';
  try{
    offlinePlan=await loadOfflinePlan();
    try{const sample=offlinePlan.patients.find(p=>p.id===new URLSearchParams(location.search).get('patient'))||offlinePlan.patients[0];const r=await fillFetch(sample?.pages[3]||sample?.pages[0]||'index.php');if(r.ok){const n=(await r.arrayBuffer()).byteLength;if(n>1000)offlinePlan.page_bytes_estimate=n}}catch(e){}
    const current=new URLSearchParams(location.search).get('patient'),prev=offlineState().patients||[];
    const ids=offlinePlan.patients.map(p=>p.id);
    const defaults=current&&ids.includes(current)?[current]:(prev.filter(id=>ids.includes(id)).length?prev.filter(id=>ids.includes(id)):ids);
    list.innerHTML='';
    for(const p of offlinePlan.patients){
      const row=document.createElement('label');row.className='offline-patient-row';
      const box=document.createElement('input');box.type='checkbox';box.value=p.id;box.checked=defaults.includes(p.id);box.addEventListener('change',updateOfflineEstimate);
      const name=document.createElement('span');name.textContent=p.name+(p.id===current?' (this patient)':'');
      const size=document.createElement('small');size.textContent=`${p.photo_count} photo${p.photo_count===1?'':'s'} · ${fmtBytes(p.photo_bytes+p.pages.length*offlinePlan.page_bytes_estimate)}`;
      row.append(box,name,size);list.append(row);
    }
    if(!offlinePlan.patients.length)list.innerHTML='<p class="muted tiny">No patients are available to this account. The app itself will still be saved.</p>';
    await updateOfflineEstimate();
    if(!offlinePlan.patients.length)document.getElementById('offline-start').disabled=false;
  }catch(e){list.innerHTML='';const p=document.createElement('p');p.className='offline-warn';p.textContent=e.message;list.append(p);document.getElementById('offline-start').disabled=true}
}
async function runOfflineSave(ids,opts){
  opts=opts||{};if(offlineBusy)return false;offlineBusy=true;offlineProgressLabel='Saving…';renderOffline();
  const prog=document.getElementById('offline-progress'),txt=document.getElementById('offline-progress-text'),fails=document.getElementById('offline-failures'),start=document.getElementById('offline-start');
  if(start)start.disabled=true;if(fails)fails.hidden=true;
  const say=m=>{if(txt)txt.textContent=m};
  try{
    if(!('caches'in window))throw Error('This browser does not support saving the app for offline use.');
    if(navigator.storage?.persist)await navigator.storage.persist().catch(()=>{});
    const plan=opts.plan||await loadOfflinePlan();
    ids=ids.filter(id=>plan.patients.some(p=>p.id===id));
    say('Saving queued changes, then refreshing the offline copy…');
    await prepareFreshOfflineCopy();
    const have=await offlineCachedUrls(),items=offlineItems(plan,ids);
    const todo=[],failures=[],assets=new Set();let done=0,bytes=0,quota=false,N=items.length;
    for(const it of items){if(it.kind==='photo'&&have.has(offlineAbs(it.url))){done++;bytes+=it.bytes}else todo.push(it)}
    const tick=()=>{offlineProgressLabel=`${done}/${N}`;if(prog){prog.hidden=false;prog.max=N||1;prog.value=done}say(`Saving ${done} of ${N} · ${fmtBytes(bytes)}`);renderOffline()};
    tick();
    const save=async it=>{
      try{
        const r=await fillFetch(it.url);
        rejectIfNotReal(r,it.url,it.kind);
        const buf=await r.arrayBuffer(),type=r.headers.get('Content-Type')||'application/octet-stream';
        if(it.kind==='page'){const text=new TextDecoder().decode(buf);if(!text.includes('data-app-version'))throw Error('Signed out. Sign in again and retry.');if(it.harvest)for(const m of text.matchAll(/(?:src|href)="(index\.php\?action=(?:avatar|avatar-generic|avatar-placeholder|icon)[^"]*)"/g))assets.add(m[1].replace(/&amp;/g,'&'))}
        const cache=await caches.open(it.cache),res=new Response(buf,{status:200,headers:{'Content-Type':type,'X-SWCV-Saved':new Date().toISOString()}});
        await cache.put(offlineAbs(it.url),res.clone());for(const a of it.alias||[])await cache.put(a,res.clone());
        bytes+=buf.byteLength;
      }catch(e){if(e&&(e.name==='QuotaExceededError'||/quota/i.test(String(e.message||''))))quota=true;else failures.push({url:it.url,kind:it.kind,patient:it.patient,why:e.message||String(e)})}
      done++;tick();
    };
    const run=async list=>{let i=0;await Promise.all([0,1,2,3].map(async()=>{while(i<list.length&&!quota)await save(list[i++])}))};
    await run(todo);
    if(!quota&&assets.size){const extra=[...assets].map(u=>({url:u,cache:OFFLINE_SHELL,kind:'app',bytes:20000}));N+=extra.length;await run(extra)}
    await offlineSwPost({type:'swcv-offline-reindex'});
    if(fails){const ul=fails.querySelector('ul');ul.innerHTML='';failures.slice(0,200).forEach(f=>{const li=document.createElement('li');li.textContent=`${f.kind}: ${f.url.replace(/^index\.php\?/,'')} (${f.why})`;ul.append(li)});fails.querySelector('summary').textContent=`${failures.length} item${failures.length===1?'':'s'} could not be saved`;fails.hidden=!failures.length}
    if(quota)throw Error(`This device ran out of browser storage after ${fmtBytes(bytes)}. Offline mode was not turned on. Choose fewer patients, free up space, or remove other device copies, then try again.`);
    if(failures.some(f=>f.url==='index.php'))throw Error('The front page could not be saved, so Offline mode was not turned on.'+(failures[0]?' '+failures[0].why:''));
    for(const id of ids){const p=plan.patients.find(x=>x.id===id);await metaPut(id,{complete:!failures.some(f=>f.patient===id),at:Date.now(),revision:p?.revision}).catch(()=>{})}
    const names=ids.map(id=>plan.patients.find(p=>p.id===id)?.name||id);
    await writeOfflineState({on:true,at:Date.now(),version:plan.version,patients:ids,patientNames:names,items:done-failures.length,bytes,failed:failures.length,note:'When on, the app answers every request from this device, the front page included.'});
    say(`Offline mode is on. Saved ${done-failures.length} of ${N} items (${fmtBytes(bytes)}) to this device.`+(failures.length?` ${failures.length} failed; see the list below.`:''));
    return true;
  }catch(e){say(e.message||String(e));if(opts.auto)throw e;return false}
  finally{offlineBusy=false;offlineProgressLabel='';renderOffline();if(start)start.disabled=false;refreshSync?.().catch(()=>{})}
}
async function turnOfflineOff(){
  const st=offlineState();await writeOfflineState(Object.assign({},st,{on:false}));
  if(typeof pendingStatus==='function')await pendingStatus();
  const q=await outboxAll().catch(()=>[]);
  if(q.length&&navigator.onLine&&pendingBtn&&confirm(`Offline mode is off. ${q.length} change${q.length===1?' was':'s were'} saved on this device while it was on. Review and sync ${q.length===1?'it':'them'} to the server now?`))pendingBtn.click();
  else location.reload();
}
async function offlineAutoUpdate(version){
  const key='swcv-offline-autoupdate';const token=String(version||'')+'@'+APP_VERSION;try{if(sessionStorage.getItem(key)===token)return;sessionStorage.setItem(key,token)}catch(e){}
  const st=offlineState();
  try{await runOfflineSave(st.patients||[],{auto:true});location.replace(location.href)}
  catch(e){const s=offlineState();await writeOfflineState(Object.assign({},s,{note:'A new app version is available, but the offline copy could not be updated: '+(e.message||e)+' Use Update offline copy while online.'}))}
}
document.querySelectorAll('[data-offline-toggle]').forEach(btn=>btn.addEventListener('click',()=>{if(offlineBusy){openOfflineDialog();return}if(offlineModeOn())turnOfflineOff();else{document.getElementById('pwa-cache-dialog')?.close();openOfflineDialog()}}));
document.querySelectorAll('[data-offline-info]').forEach(btn=>btn.addEventListener('click',()=>{offlineInfoDialog?.showModal()}));
document.querySelector('[data-offline-update]')?.addEventListener('click',()=>{const st=offlineState();runOfflineSave(st.patients||[]).then(ok=>{if(ok&&st.on)location.reload()})});
document.getElementById('offline-start')?.addEventListener('click',async()=>{const ok=await runOfflineSave(selectedOfflineIds(),{plan:offlinePlan||undefined});if(ok)setTimeout(()=>{if(offlineDialog.open)offlineDialog.close()},1600)});
[offlineDialog,offlineInfoDialog].forEach(d=>{if(!d)return;d.querySelectorAll('[data-close]').forEach(b=>b.addEventListener('click',()=>d.close()));d.addEventListener('click',e=>{if(e.target===d)d.close()})});
offlineDialog?.addEventListener('cancel',e=>{if(offlineBusy){e.preventDefault()}});
(async()=>{
  const st=offlineState();
  if('caches'in window){try{
    const flagRes=await (await caches.open(OFFLINE_STATE)).match(OFFLINE_FLAG),flag=flagRes?await flagRes.json():null;
    const front=await (await caches.open(OFFLINE_SHELL)).match(offlineAbs('index.php'));
    if(st.on&&!front){if(navigator.onLine){offlineAutoUpdate(st.version||'rebuild');return}await writeOfflineState(Object.assign({},st,{on:false,note:'The browser cleared the offline copy, so Offline mode was turned off. Turn it on again while online.'}));return}
    if(flag&&!localStorage.getItem(OFFLINE_LS)&&flag.on&&front)await writeOfflineState(flag);
    else if(st.on&&!(flag&&flag.on))await writeOfflineState(st);
  }catch(e){}}
  renderOffline();
})();
renderOffline();
JS;}
