<?php

if(date('i') > 10){
    $chk_file = date('YmdH0000').".txt";
}else{
    if(date('H') <> '00'){
        $last = sprintf('%02s', date('H') - 1);
        $chk_file = date('Ymd').$last.'0000.txt';
    }else{
        $chk_file = "nothing.txt";
    }
}
$save_path = storage_path('app/privacy/chc_air/'); 

if(file_exists($save_path.$chk_file)){    
    $air_data = unserialize(file_get_contents($save_path.$chk_file));
}elseif($chk_file == "nothing.txt"){    
    $prev_hour = sprintf('%02s', date('H') - 1);
    $backup_file = date('Ymd') . $prev_hour . '0000.txt';
    if(file_exists($save_path.$backup_file)){
        $air_data = unserialize(file_get_contents($save_path.$backup_file));
    } else {
        $air_data = [];
    }
}else{    
    $url = env('AIR_API_URL');

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_HEADER, 0);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT_MS, 500); 
    curl_setopt($ch, CURLOPT_TIMEOUT_MS, 1500);       
    $html = curl_exec($ch);
    curl_close($ch);
    $data = json_decode($html);        

    // API 維護或故障時回傳的不是測站清單，而是錯誤訊息 (例如 {"success":false,"s_message":"系統維護中"})，
    // 甚至是一段 HTML。只留下確實是測站資料的項目；一筆都沒有就當成沒拿到，改用下面的快取。
    $air_rows = [];
    if (is_array($data) || is_object($data)) {
        foreach ($data as $air_row) {
            if (is_object($air_row) && isset($air_row->sitename) && property_exists($air_row, 'aqi')
                && property_exists($air_row, 'status') && isset($air_row->publishtime) && property_exists($air_row, 'county')) {
                $air_rows[] = $air_row;
            }
        }
    }
    $data = $air_rows;
    if(file_exists($save_path.date('Ymd').'.txt')){
        $count = file_get_contents($save_path.date('Ymd').'.txt');
    }else{
        $count = 0;
    }
    if(file_exists($save_path.date('Ymd').'.txt')){
        $file_count = fopen($save_path.date('Ymd').'.txt','w');    
        $count++;
        fwrite($file_count,$count);
        fclose($file_count);
    }
    
    if(!isset($data) || empty($data)){
        $files = glob($save_path . date('Ymd') . '*.txt');
        if (!empty($files)) {
            $air_data = unserialize(file_get_contents(end($files)));
        } else {
            $air_data = [];
        }
    }else{
        foreach($data as $k=>$v){
            $select_data[$v->county][] = $v->sitename;
            $air_data[$v->sitename]['AQI'] = $v->aqi;
            $air_data[$v->sitename]['Status'] = $v->status;
            $air_data[$v->sitename]['PublishTime'] = $v->publishtime;
        }
        if(!isset($v->publishtime)){
            $fname = "no_publishtime";
            $air_data = [];
        }else{
            $fname = str_replace('/','',$v->publishtime);
        }        
        $fname = str_replace(' ','',$fname);
        $fname = str_replace(':','',$fname);
        
        if(is_dir($save_path)) {        
            delete_dir($save_path);
        }
        mkdir($save_path, 0755, true);
        $file = fopen($save_path.$fname.'.txt','w');
        fwrite($file,serialize($air_data));
    }
}

$SiteName = $request->input('SiteName');

$options = "";
if(!isset($air_data[$SiteName]) and $SiteName != null){
    $SiteName = "彰化";
}
if(empty($_COOKIE['chc_air'])){
    $select_site = "彰化";
}else{
    $select_site = $_COOKIE['chc_air'];
    if($SiteName) $select_site = $SiteName;
}

setcookie("chc_air", $select_site, time()+31556926);

foreach($air_data as $k=>$v){
    $selected = ($k == $select_site) ? "selected" : "";
    $options .= "<option value='$k' $selected>$k</option>";
}

// 判斷 AQI 與對應圖示/無障礙替代文字
$aqi_status_text = "未知";
if(isset($air_data[$select_site]['AQI'])){
    $aqi_val = $air_data[$select_site]['AQI'];
    if($aqi_val <= 50){
        $img = "50.jpg";
        $aqi_status_text = "良好 (AQI ".$aqi_val.")";
    } elseif($aqi_val >= 51 && $aqi_val <= 100){
        $img = "100.jpg";
        $aqi_status_text = "普通 (AQI ".$aqi_val.")";
    } elseif($aqi_val >= 101 && $aqi_val <= 150){
        $img = "150.jpg";
        $aqi_status_text = "對敏感族群不健康 (AQI ".$aqi_val.")";
    } elseif($aqi_val >= 151 && $aqi_val <= 200){
        $img = "200.jpg";
        $aqi_status_text = "對所有族群不健康 (AQI ".$aqi_val.")";
    } elseif($aqi_val >= 201){
        $img = "300.jpg";
        $aqi_status_text = "非常不健康至危害 (AQI ".$aqi_val.")";
    }
} else {
    $img = "000.jpg";
    $aqi_status_text = "暫無資料";
}
?>

<div class="container-fluid p-0">
    <div class="card border-0 rounded-0">
        <div class="card-body p-0">
            <div class="form-group mb-0">
                {{-- 無障礙 HM1130100C 修正：新增對應標籤以利螢幕閱讀器辨識 --}}
                <label for="SiteName" class="sr-only">選擇空氣品質測站</label>
                <select name="SiteName" id="SiteName" class="form-control custom-select rounded-0 shadow-sm font-weight-bold text-dark border-top-0 border-left-0 border-right-0" title="請選擇空氣品質測站" aria-label="選擇空氣品質測站">
                    <?php echo $options; ?>
                </select>
            </div>

            <div class="text-center py-3 bg-white">
                <p class="text-muted small mb-0 font-weight-bold">空氣品質指標 (AQI)</p>
                <h1 class="display-3 font-weight-bold mb-2 text-dark">
                    <?php
                        if(isset($air_data[$select_site]['AQI'])){
                            echo $air_data[$select_site]['AQI'];
                        } else {
                            echo '--';
                        }
                    ?>
                </h1>
                
                <div class="w-100">
                    {{-- 無障礙 HM1240401C 修正：替圖片加上具體反映空氣品質狀態的 alt 文字 --}}
                    <img src="{{ asset('images/chc_air/'.$img) }}" class="w-100 d-block" alt="空氣品質等級圖示：目前狀態為{{ $aqi_status_text }}">
                </div>
            </div>

            <div class="text-right text-muted pr-2 pb-2 bg-white">
                <small class="font-italic">
                    觀測發布時間：
                    <?php
                        if(isset($air_data[$select_site]['PublishTime'])){
                            echo $air_data[$select_site]['PublishTime'];
                        } else {
                            echo '暫無資料';
                        }
                    ?>
                </small>
            </div>
        </div>
    </div>
</div>

<script>
    $('#SiteName').change(
        function(){
            location = "?SiteName=" + encodeURIComponent($('#SiteName').val());
        }
    );
</script>