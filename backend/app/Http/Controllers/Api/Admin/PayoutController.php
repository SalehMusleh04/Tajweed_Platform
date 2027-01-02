<?php
namespace App\Http\Controllers\Api\Admin;
use App\Http\Controllers\Controller;
use App\Models\Payout;
use App\Models\User;
use App\Services\EarningsService;
use App\Services\FinancialWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class PayoutController extends Controller
{
    public function index() { return response()->json(['data' => Payout::query()->latest('id')->get()]); }
    public function show(Payout $payout) { return response()->json(['data' => $payout]); }
    public function store(Request $request, EarningsService $earnings, FinancialWorkflowService $financial)
    { $data=$request->validate(['teacher_id'=>'required|integer','amount'=>'required|numeric|min:0.001','notes'=>'nullable|string|max:2000']); $teacher=User::where('id',$data['teacher_id'])->where('role','teacher')->firstOrFail(); $amount=number_format((float)$data['amount'],3,'.',''); return response()->json(['data'=>DB::transaction(function() use($teacher,$amount,$data,$earnings,$financial){ $teacher=User::query()->lockForUpdate()->findOrFail($teacher->id); $available=$earnings->calculate($teacher->id)['total_teacher_earnings']; $allocated=Payout::where('teacher_id',$teacher->id)->whereIn('status',['pending','approved','paid'])->sum('amount'); abort_unless(bccomp(bcsub((string)$available,(string)$allocated,3),$amount,3)>=0,422); return $financial->payout($teacher,$amount,$data['notes']??null); })],201); }
    public function update(Request $request, Payout $payout)
    { $data=$request->validate(['status'=>'required|in:approved,paid,rejected','notes'=>'nullable|string|max:2000']); return response()->json(['data'=>DB::transaction(function() use($payout,$data,$request){$record=Payout::query()->lockForUpdate()->findOrFail($payout->id); $allowed=['pending'=>['approved','rejected'],'approved'=>['paid'],'paid'=>[],'rejected'=>[]]; abort_unless(in_array($data['status'],$allowed[$record->status]??[],true),409); $record->status=$data['status']; $record->processed_by=$request->user()->id; if(array_key_exists('notes',$data)) $record->notes=$data['notes']; $record->save(); return $record;})]); }
}
