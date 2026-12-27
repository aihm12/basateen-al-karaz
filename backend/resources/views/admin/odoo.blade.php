@extends('admin.layout')
@section('title', 'الربط مع Odoo')
@section('content')
<div class="page-heading">
    <div><p class="eyebrow">الربط مع أنظمة الشركة</p><h1>ربط المتجر مع Odoo</h1>
        <p class="muted">تُحدَّث أسعار الأصناف المرتبطة وصورها والكميات المتتبعة {{ config('odoo.scheduled_sync') ? 'كل 15 دقيقة أثناء تشغيل المجدول' : 'عند طلب التحديث' }}. تُستخدم صورة المتجر عند غياب صورة Odoo.</p></div>
    <span class="badge {{ $configured ? 'ready' : 'pending' }}">{{ $configured ? 'تم إدخال الإعدادات' : 'بانتظار إعداد الاتصال' }}</span>
</div>
@php($rotation = \App\Services\OdooKeyRotation::status())
@if($rotation)
    <section class="panel" aria-label="تجديد مفتاح الربط">
        <h2>التجديد التلقائي لمفتاح أودو <span class="badge {{ $rotation['warning'] ? 'pending' : 'ready' }}">{{ $rotation['warning'] ? 'يحتاج متابعة' : 'مفعّل' }}</span></h2>
        <p>يُفحص المفتاح كل ساعة أثناء تشغيل المجدول. يبدأ التجديد قبل انتهاء الصلاحية بسبعة أيام. التوقيت بتوقيت الرياض.</p>
        <div class="filters">
            @foreach(['checked'=>'آخر فحص ناجح','renewed'=>'آخر تجديد','due'=>'بداية التجديد القادم','expires'=>'انتهاء الصلاحية'] as $field => $label)
                <div><span class="muted">{{ $label }}</span><br><strong dir="ltr">{{ $rotation[$field] ?? '—' }}</strong></div>
            @endforeach
        </div>
    </section>
@endif
@if(!$configured)
    <section class="panel">
        <h2>تجهيز الاتصال</h2>
        @if(app()->isLocal())<p>افتح <bdi>Connect-Odoo.cmd</bdi> من مجلد المشروع على جهازك، ثم أدخل رابط نظام الشركة واسم القاعدة ومفتاح الربط في النافذة المحلية.</p>@endif
        <p>يلزم رابط نظام الشركة باسم النطاق الآمن ومفتاح مستخدم مخصص للقراءة. قد يتطلب الخادم كذلك اسم قاعدة البيانات.</p>
        <p class="muted">يُحفظ المفتاح على الخادم فقط. بعد إكمال الإعداد يمكنك فحص الاتصال واختيار المستودع ومقارنة الأصناف.</p>
    </section>
@else
    @foreach($groups ?? [] as $group)
        <section class="panel">
            <div class="page-heading"><div><p class="eyebrow">الفرع رقم {{ $group->branch_id }} · المستودع رقم {{ $group->warehouse_id }}</p>
            <h2>{{ $group->total }} صنفًا مرتبطًا</h2>
            <p class="muted">آخر تحديث <bdi>{{ $group->last_sync }}</bdi> · {{ $group->tracked }} بتتبّع كميات · {{ $group->issues }} للمراجعة</p></div>
            <form method="post" action="{{ route('admin.odoo.refresh') }}">@csrf
                <input type="hidden" name="warehouse" value="{{ $group->warehouse_id }}">
                <input type="hidden" name="branch" value="{{ $group->branch_id }}">
                <button class="btn">تحديث الأسعار والصور والمخزون</button>
                <button class="btn secondary" formaction="{{ route('admin.odoo.preview') }}" name="new_only" value="1">مراجعة الأصناف الجديدة @isset($group->pending)({{ $group->pending > 50 ? 'أكثر من 50' : $group->pending }})@endisset</button>
            </form></div>
            @if($group->tracked < $group->total)<p class="soft-note">الأصناف غير المتتبعة في Odoo تُباع دون حدّ مخزون ما لم تُحدّد لها كمية محلية. راجع وحدة البيع قبل الإطلاق.</p>@endif
            <small>تحتاج السلع الجديدة لاختيار القسم وتفعيل المنتج. إذا تغيّرت هوية الصنف أو وحدته في Odoo يتوقف بيعه للمراجعة.</small>
            @if(config('odoo.kg_categories'))<p>كل وحدة عامة تعادل كيلو واحدًا في {{ \App\Models\Category::whereIn('id',config('odoo.kg_categories'))->pluck('name_ar')->join('، ') }}. يبقى عدد الوحدات كما هو في عرض السعر.</p>@endif
        </section>
    @endforeach
    <form method="post" action="{{ route('admin.odoo.check') }}" class="filters">
        @csrf
        <button class="btn secondary">{{ isset($preview) ? 'تغيير خيارات المعاينة' : 'فحص الاتصال واستعراض أصناف Odoo' }}</button>
        <a href="{{ route('admin.odoo') }}">الأصناف المرتبطة</a>
    </form>
    @if(isset($linkedProducts) && $linkedProducts->isNotEmpty())
        <section class="panel table-wrap">
            <h2>أصناف المتجر</h2>
            <p class="muted">اختر الاسم لمراجعة الصورة والقسم وحالة النشر. يتطلب إرسال عرض السعر موافقة المدير من تفاصيل الطلب. {{ config('odoo.send_quotes') && config('odoo.partner_id') ? '' : 'الإرسال معطّل حاليًا.' }}</p>
            <table><thead><tr><th>المنتج</th><th>القسم</th><th>وحدة البيع</th><th>سعر المتجر</th><th>المخزون</th><th>الحالة</th></tr></thead><tbody>
            @foreach($linkedProducts as $p)
                <tr><td><a href="{{ route('admin.products.edit',$p->product) }}">{{ $p->name }}</a><small dir="ltr">Odoo #{{ $p->remote_id }}</small></td>
                <td>{{ $p->category }}</td><td>{{ $p->unit }}</td><td>{{ $p->price }} ر.س</td>
                <td>{{ $p->stock_quantity ?? 'غير متتبّع' }}</td>
                <td>@if($p->issue){{ $p->issue }}@else<span class="badge {{ $p->is_active && $p->is_available ? 'ready' : 'pending' }}">{{ !$p->is_active ? 'مسودة' : ($p->is_available ? 'منشور' : 'موقوف') }}</span>@endif</td></tr>
            @endforeach
            </tbody></table>
        </section>
    @endif
@endif
@isset($warehouses)
    <section class="panel">
        <h2>نجح الاتصال</h2>
        @if($notice)<p>{{ $notice }}</p>@endif
        <form class="filters" method="post" action="{{ route('admin.odoo.preview') }}">
            @csrf
            <label>الفرع
            <select name="branch" required>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>
            <label>المعاينة
            <select name="warehouse" required>
                @foreach($warehouses as $w)<option value="{{ $w['id'] }}">{{ $w['company_id'][1] ?? '' }} · {{ $w['name'] }}</option>@endforeach
                @unless(config('odoo.warehouse_id'))<option value="0">الأصناف والأسعار فقط</option>@endunless
            </select></label>
            <button class="btn">معاينة الأصناف</button>
        </form>
    </section>
@endisset
@isset($preview)
    <h2>{{ $branch->name }} · {{ $preview['location']['name'] }}</h2>
    @php($withStock = $preview['location']['id'] > 0)
    @if($preview['newOnly'])
        <p class="soft-note">تعرض هذه القائمة السلع الجديدة غير المرتبطة منذ بدء المزامنة. للأصناف الأقدم افتح المعاينة الكاملة.</p>
    @endif
    @if($withStock && count($preview['items']))
        <form method="post" action="{{ route('admin.odoo.add') }}" id="import-goods">@csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <p class="soft-note">يضم نظام الشركة أنشطة متعددة. لاستيراد سلعة غذائية جديدة، حدّد قسمها في الجدول. تجاهل خدمات المغسلة والتكرارات. الربط بالمعرّف مستقل عن تشابه الأسماء.</p>
        </form>
    @endif
    <p class="muted">نقارن المرجع الداخلي برمز كل حجم في المتجر. تحقّق من وحدة البيع والضريبة قبل اعتماد السعر. {{ $withStock ? 'الكمية المعروضة في Odoo هي الكمية المتاحة بعد الحجوزات.' : 'هذه المعاينة لا تشمل كميات المخزون.' }}</p>
    <section class="panel table-wrap"><table>
        <thead><tr><th>الصنف في Odoo</th><th>الصنف في المتجر</th><th>سعر Odoo</th><th>سعر المتجر</th>@if($withStock)<th>المتاح في المستودع</th><th>مخزون الفرع</th>@endif<th>المطابقة</th></tr></thead>
        <tbody>
        @forelse($preview['items'] as $item)
            <tr>
                <td>{{ $item['name'] }}<small>{{ $item['type'] }} · {{ $item['unit'] }}</small><small dir="ltr">{{ $item['sku'] }}</small></td>
                <td>{{ $item['local_name'] ?? '—' }}</td>
                <td>{{ $item['price'] }} {{ $item['currency'] }}</td>
                <td>{{ isset($item['local_price']) ? $item['local_price'].' ر.س' : '—' }}</td>
                @if($withStock)
                    <td>{{ isset($item['free']) ? $item['free'].' '.$item['unit'] : 'غير متابع' }}</td>
                    <td>{{ $item['local_stock'] ?? '—' }}</td>
                @endif
                <td>{{ $item['status'] }}
                @if($withStock && !$item['linked'] && $item['type']==='سلعة')
                    <select form="import-goods" name="sections[{{ $item['id'] }}]" aria-label="قسم {{ $item['name'] }}">
                        <option value="">تجاهل</option>
                        @foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name_ar }}</option>@endforeach
                    </select>
                @endif</td>
            </tr>
        @empty
            <tr><td colspan="{{ $withStock ? 7 : 5 }}" class="empty">لا توجد أصناف معروضة للبيع في هذه الصفحة.</td></tr>
        @endforelse
        </tbody>
    </table></section>
    @if($withStock && count($preview['items']))
        <div class="filters"><label><input type="checkbox" form="import-goods" name="confirm" value="1" required> راجعت السلع والأقسام المحددة في هذه الصفحة</label>
        <button class="btn" form="import-goods">إضافة المحدد كمسودات</button></div>
    @endif
    @if($preview['next'])
        <form method="post" action="{{ route('admin.odoo.preview') }}">@csrf
            <input type="hidden" name="branch" value="{{ $branch->id }}">
            <input type="hidden" name="warehouse" value="{{ $preview['location']['id'] }}">
            <input type="hidden" name="after" value="{{ $preview['next'] }}">
            <input type="hidden" name="new_only" value="{{ (int) $preview['newOnly'] }}">
            <button class="btn secondary">الأصناف التالية</button>
        </form>
    @endif
@endisset
@endsection
