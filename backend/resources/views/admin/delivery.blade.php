@extends('admin.layout')
@section('title','الفروع والتوصيل')
@section('content')
<div class="page-heading"><div><p class="eyebrow">متى وأين نوصل</p><h1>الفروع والتوصيل</h1><p class="muted">التوصيل فوري يوميًا من ٧ صباحًا حتى ١ بعد منتصف الليل بتوقيت السعودية. تُحسب المسافة بخط مستقيم من الفرع إلى نقطة العميل داخل أحياء الرياض.</p></div></div>
<h2>الفروع</h2>
@php
$fields=['name'=>['label'=>'اسم الفرع','required'=>true],'phone'=>['label'=>'الهاتف'],'address'=>['label'=>'العنوان'],'is_active'=>['label'=>'حالة الفرع','options'=>[1=>'فعال',0=>'موقوف']],'pickup_enabled'=>['label'=>'الاستلام من الفرع','options'=>[1=>'متاح',0=>'غير متاح']],'delivery_enabled'=>['label'=>'التوصيل','options'=>[1=>'متاح',0=>'غير متاح']]];
@endphp
@foreach($branches as $record)<section class="panel"><details><summary>{{ $record->name }}</summary>@include('admin.record-form',['action'=>route('admin.branches.save',$record),'formKey'=>'branch-'.$record->id])</details></section>@endforeach
<h2>رسوم التوصيل داخل الرياض</h2>
@foreach($branches as $branch)
<section class="panel">
<h3>{{ $branch->name }}</h3>
<p class="muted">تُطبّق الرسوم بعد الخصم. كل كيلومتر إضافي أو جزء منه يُحسب كاملًا. حفظ التسعيرة يفعّل حساب المسافة لهذا الفرع.</p>
@php
$fields = [
    'latitude'=>['label'=>'خط عرض الفرع','type'=>'number','step'=>'0.0000001','required'=>true],
    'longitude'=>['label'=>'خط طول الفرع','type'=>'number','step'=>'0.0000001','required'=>true],
];
foreach ([
    'free_km'=>['مجاني حتى (كم)',2], 'near_km'=>['نهاية الشريحة الأولى (كم)',5], 'near_fee'=>['رسوم الشريحة الأولى (ريال)',7],
    'far_km'=>['نهاية الشريحة الثانية (كم)',10], 'far_fee'=>['رسوم الشريحة الثانية (ريال)',12], 'extra_fee'=>['لكل كم بعد الشريحة الثانية (ريال)',1],
    'minimum'=>['أدنى قيمة للسلة (ريال)',50], 'free_above'=>['توصيل مجاني من (ريال، اختياري)',150],
    'max_km'=>['أقصى مسافة (كم، اتركها فارغة لكل الأحياء المشمولة)',null]
] as $key=>[$caption,$initial]) {
    $fields[$key]=['label'=>$caption,'type'=>'number','step'=>str_ends_with($key,'_km')?'0.001':'0.01','min'=>0,'required'=>!in_array($key,['free_above','max_km']),'default'=>$branch->delivery_pricing ? null : $initial];
}
$record=(object)(['latitude'=>$branch->latitude,'longitude'=>$branch->longitude]+($branch->delivery_pricing??[]));
@endphp
@include('admin.record-form',['action'=>route('admin.branches.distance',$branch),'formKey'=>'distance-'.$branch->id])
</section>
@endforeach
@if($branches->contains(fn($b)=>!$b->delivery_pricing))
<h2>مناطق الفروع التي تعمل برسوم الحي</h2>
@php
$fields=['branch_id'=>['label'=>'الفرع','options'=>$branches->pluck('name','id'),'required'=>true],'name'=>['label'=>'اسم المنطقة','required'=>true],'delivery_fee'=>['label'=>'رسوم التوصيل','type'=>'number','step'=>'0.01','min'=>0,'default'=>0,'required'=>true],'minimum_order'=>['label'=>'الحد الأدنى للطلب','type'=>'number','step'=>'0.01','min'=>0,'default'=>0,'required'=>true],'free_delivery_above'=>['label'=>'توصيل مجاني ابتداءً من (اختياري)','type'=>'number','step'=>'0.01','min'=>0],'estimated_minutes'=>['label'=>'الوقت المتوقع بالدقائق','type'=>'number','min'=>1,'default'=>60,'required'=>true],'districts_text'=>['label'=>'الأحياء — كل حي في سطر','type'=>'textarea','required'=>true],'is_active'=>['label'=>'الحالة','options'=>[1=>'فعالة',0=>'موقوفة'],'default'=>1]];
@endphp
@foreach($zones->concat([new \App\Models\DeliveryZone]) as $record)
@php
$record->districts_text=implode("\n",$record->districts??[]);
@endphp
<section class="panel"><details><summary>{{ $record->name??'＋ إضافة منطقة توصيل' }}</summary>@include('admin.record-form',['action'=>route('admin.zones.save',$record->id),'formKey'=>'zone-'.($record->id??'new')])</details></section>@endforeach
@endif
@endsection

