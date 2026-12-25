<?php

namespace App\Http\Controllers;

use App\User;
use App\Wrench;
use Illuminate\Http\Request;
Use SQLite3;
use Illuminate\Support\Facades\Mail;

class WrenchController extends Controller
{
    public function __construct()
    {        
        // storage_path() 會自動將相對路徑轉為絕對路徑
        $dbPath = storage_path(env('SQLITE', 'app/privacy/chcschool_qa.db'));
        $this->db = new SQLite3($dbPath);
    }

    /**
     * 執行 SQL。值一律用參數帶入，不可直接接進 SQL 字串 (防 SQL injection)。
     */
    private function run($sql, array $values = [])
    {
        $statement = $this->db->prepare($sql);
        foreach (array_values($values) as $index => $value) {
            $type = $value === null ? SQLITE3_NULL : (is_int($value) ? SQLITE3_INTEGER : SQLITE3_TEXT);
            $statement->bindValue($index + 1, $value, $type);
        }

        return $statement->execute();
    }

    public function index($page=null)
    {
        //$wrenches = Wrench::orderBy('id','DESC')->paginate('10');
        //$sql = "INSERT INTO wrenches (user_id, content, created_at,updated_at) VALUES ('1', 'test title', '2021-08-11 12:00','2021-08-11 13:00');";
        //$sql ="select * from wrenches";
        //$this->db->exec($sql);
        //$ret = $this->db->query($sql);
        //while($row = $ret->fetchArray(SQLITE3_ASSOC)){
        //    echo $row['content']."<br>";
        //}
        $page = max(1, (int) $page);
        $n1 = ($page-1)*10;
        $admin =(auth()->user()->code == env('ADMIN_CODE') and auth()->user()->username == env('ADMIN_USERNAME'))?"1":"";
        if(session('sys_login')==1){
            $admin = "1";
        }
        $ret = $this->run('select * from wrenches order by id DESC limit ?, 10', [$n1]);
        $i=0;
        $wrenches = [];
        while($row = $ret->fetchArray(SQLITE3_ASSOC)){
            $wrenches[$i]['id'] = $row['id'];
            //$user = User::find($row['user_id']);
	    //$wrenches[$i]['username'] = $user->name;
	    $wrenches[$i]['school'] = $row['school'];
	    $wrenches[$i]['job_title'] = $row['job_title'];
	    $wrenches[$i]['name'] = $row['name'];
            $wrenches[$i]['content'] = $row['content'];
            $wrenches[$i]['reply'] = $row['reply'];
            if(!isset($row['show'])) $row['show'] = 0;
            $wrenches[$i]['show'] = $row['show'];
            $wrenches[$i]['created_at'] = $row['created_at'];
            $wrenches[$i]['updated_at'] = $row['updated_at'];
            $i++;
        }

        $sql = "SELECT COUNT(*) as pages FROM wrenches;";
        $this->db->exec($sql);
        $ret = $this->db->query($sql);
        $pages = 0;
        while($row = $ret->fetchArray(SQLITE3_ASSOC)){
            $pages = $row['pages'];
        }

        $disabled1 = ($page==1)?"disabled":"";
        $disabled2 = ($page*10>=$pages)?"disabled":"";
        $page1 = ($page==1)?$page:$page-1;
        $page2 = ($page*10>=$pages)?$page:$page+1;
        $data = [
            'admin'=>$admin,
            'wrenches'=>$wrenches,
            'pages'=>$pages,
            'disabled1'=>$disabled1,
            'disabled2'=>$disabled2,
            'page1'=>$page1,
            'page2'=>$page2,
        ];
        return view('wrenches.index',$data);
    }

    public function store(Request $request)
    {
        $request->validate([
            'files.*' => 'file|max:10240|mimes:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,odt,ods,txt',
        ]);
        $now = date('Y-m-d H:i:s');
        $this->run('INSERT INTO wrenches (school, job_title, name, email, content, show, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 0, ?, ?)', [
            auth()->user()->school, auth()->user()->title, auth()->user()->name, $request->input('email'), (string) $request->input('content'), $now, $now,
        ]);

        $id = $this->db->lastInsertRowID();

        //處理檔案上傳
        if ($request->hasFile('files')) {
            $files = $request->file('files');
            foreach($files as $file){
                $info = [
                    'mime-type' => $file->getMimeType(),
                    'original_filename' => $file->getClientOriginalName(),
                    'extension' => $file->getClientOriginalExtension(),
                    'size' => $file->getClientSize(),
                ];
                $file->storeAs('public/wrenches/'.$id, $info['original_filename']);
            }
        }

        $att['email'] = $request->input('email');
        $user = User::where('id',auth()->user()->id)->first();
        $user->update($att);

        $subject = '學校網站平台'.$user->school.'回報系統錯誤與建議';
        $body = $request->input('content');
        $string = $subject."\n\n".$body;
        //line_notify(env('ADMIN_LINE_KEY'),$string);
        
        //send_mail(env('ADMIN_EMAIL'),$subject,$body);
        $adminEmail = env('ADMIN_EMAIL');

        // 只有在 $adminEmail 有值且不為空時才執行寄信
        if (!empty($adminEmail)) {
            Mail::raw($body, function ($message) use ($subject, $adminEmail) {
                $message->to($adminEmail)->subject($subject);
            });
        }        
        return redirect()->route('wrench.index');
    }

    public function reply(Request $request)
    {
        $ret = $this->run('select * from wrenches where id = ?', [(int) $request->input('id')]);
        while($row = $ret->fetchArray(SQLITE3_ASSOC)){
            $this->run("update wrenches set show = '1', reply = ?, updated_at = ? where id = ?", [$request->input('reply'), date('Y-m-d H:i:s'), $row['id']]);
            $content = $row['content'];
            $user_email = $row['email'];
        }

        //$user = User::find($user_id);

        if(!empty($user_email)){
            $subject = '回覆「學校網站平台」中「系統錯誤與建議」';
            $body = "您問到：\r\n";
            $body .= $content."\r\n";
            $body .= "\r\n系統管理員回覆：\r\n";
            $body .= $request->input('reply');
            $body .= "\r\n-----這是系統信件，請勿回信-----";
            //send_mail($user_email,$subject,$body);
            Mail::raw($body, function ($body) use ($subject,$user_email){
                    $body->to($user_email)->subject($subject);
            });
        }

        return redirect()->route('wrench.index');
    }

    public function set_show(Request $request)
    {
        $id = $request->input('id');
        $this->run("update wrenches set show = '1' where id = ?", [(int) $id]);

        return redirect()->route('wrench.index');
    }

    public function destroy(Request $request)
    {
        $id = $request->input('id');
        // 轉成數字，避免 .. 之類的值刪到其他資料夾
        $id = (int) $id;
        if ($id > 0) {
            del_folder(storage_path('app/public/wrenches/' . $id));
            $this->run('delete from wrenches where id = ?', [$id]);
        }

        return redirect()->route('wrench.index');
    }

    public function download($wrench_id, $filename)
    {
        $file = storage_path('app/public/wrenches/' . (int) $wrench_id . '/' . basename($filename));
        return response()->download($file);
    }
}

