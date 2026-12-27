<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Order;
use App\Services\OdooCatalog;
use App\Services\OdooClient;
use App\Services\OdooException;
use App\Services\OdooQuotation;
use App\Services\OdooSync;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class OdooController extends Controller
{
    public function approve(Request $request, Order $order, OdooQuotation $service)
    {
        $data = $request->validate(['approval' => 'accepted', 'token' => 'required|string|size:64']);
        try {
            $remote = $service->approve($order, $request->user('staff'), $data['token']);

            return to_route('admin.orders.show', $order)->with('success', 'تم إنشاء عرض سعر مسودة في Odoo برقم '.$remote.'.');
        } catch (OdooException $e) {
            return to_route('admin.orders.show', $order)->withErrors($e->getMessage());
        }
    }

    public function index(OdooClient $client, OdooSync $sync)
    {
        $groups = $sync->links()->selectRaw('branch_id,warehouse_id,company_id,count(*) as total,sum(tracked) as tracked,count(issue) as issues,max(synced_at) as last_sync')->groupBy('branch_id', 'warehouse_id', 'company_id')->get();
        foreach ($groups as $group) {
            $group->pending = $sync->pendingCount($group->branch_id, $group->warehouse_id);
        }
        $products = $sync->links()->join('product_variants as v', 'v.id', '=', 'odoo_product_links.variant_id')
            ->join('products as p', 'p.id', '=', 'v.product_id')->join('categories as c', 'c.id', '=', 'p.category_id')
            ->join('branch_product_variants as b', fn ($join) => $join->on('b.product_variant_id', '=', 'v.id')->on('b.branch_id', '=', 'odoo_product_links.branch_id'))
            ->select(['odoo_product_links.*', 'p.id as product', 'p.name_ar as name', 'p.is_active', 'v.name_ar as unit', 'v.price', 'b.stock_quantity', 'b.is_available', 'c.name_ar as category'])
            ->orderByDesc('issue')->orderBy('c.sort_order')->orderBy('p.name_ar')->get();

        return view('admin.odoo', ['configured' => $client->configured(), 'groups' => $groups, 'linkedProducts' => $products]);
    }

    public function check(OdooClient $client, OdooCatalog $catalog)
    {
        try {
            $client->check();
            $options = $catalog->warehouseOptions();
            $branches = Branch::where('is_active', true)->when(config('odoo.branch_id'), fn ($q, $id) => $q->whereKey($id))->get();
            if ($branches->isEmpty()) {
                throw new OdooException('تم الاتصال، ولكن لا يوجد فرع متاح. راجع إعداد الفرع.');
            }

            return view('admin.odoo', $options + compact('branches') + ['configured' => true]);
        } catch (OdooException $e) {
            return to_route('admin.odoo')->withErrors($e->getMessage());
        }
    }

    public function preview(Request $request, OdooCatalog $catalog, OdooClient $client)
    {
        $data = $request->validate(['branch' => 'required|integer|min:1', 'warehouse' => 'required|integer|min:0', 'after' => 'sometimes|integer|min:0']);
        try {
            $preview = $catalog->preview((int) $data['branch'], (int) $data['warehouse'], (int) ($data['after'] ?? 0), $request->boolean('new_only'));
            $branch = Branch::findOrFail($data['branch']);

            $categories = Category::where('is_active', true)->orderBy('sort_order')->get();
            $token = Crypt::encrypt(['source' => $client->source(), 'branch' => $branch->id, 'warehouse' => $preview['location']['id'], 'expires' => now()->addMinutes(20)->timestamp,
                'names' => collect($preview['items'])->filter(fn ($item) => ! $item['linked'] && $item['type'] === 'سلعة')->pluck('name', 'id')->all()]);

            return view('admin.odoo', compact('preview', 'branch', 'categories', 'token') + ['configured' => true]);
        } catch (OdooException $e) {
            return to_route('admin.odoo')->withErrors($e->getMessage());
        }
    }

    public function refresh(Request $request, OdooSync $sync)
    {
        $data = $request->validate(['branch' => 'required|integer|min:1', 'warehouse' => 'required|integer|min:1']);
        try {
            $stats = $sync->run((int) $data['branch'], (int) $data['warehouse'], staff: $request->user('staff')->id);

            return to_route('admin.odoo')->with('success', 'تم تحديث '.$stats['refreshed'].' صنفًا و'.$stats['images'].' صورة. للمراجعة '.$stats['paused'].' صنف. أخطاء الصور '.$stats['image_errors'].'.');
        } catch (OdooException $e) {
            return to_route('admin.odoo')->withErrors($e->getMessage());
        }
    }

    public function add(Request $request, OdooSync $sync, OdooClient $client)
    {
        $data = $request->validate(['token' => 'required|string|max:64000', 'sections' => 'required|array|max:50', 'sections.*' => 'nullable|integer|min:1', 'confirm' => 'accepted']);
        try {
            $page = Crypt::decrypt($data['token']);
            if ($page['source'] !== $client->source() || ! $page['warehouse'] || $page['expires'] < time()) {
                throw new OdooException('حدّث معاينة المستودع أولًا.');
            }
            $selected = [];
            foreach (array_filter($data['sections']) as $id => $category) {
                if (! isset($page['names'][$id])) {
                    throw new OdooException('اختر سلعة من المعاينة.');
                }
                $selected[$id] = ['name' => $page['names'][$id], 'category' => (int) $category];
            }
            if (! $selected) {
                throw new OdooException('حدّد قسمًا لسلعة واحدة على الأقل.');
            }
            $stats = $sync->run($page['branch'], $page['warehouse'], $selected, false, $request->user('staff')->id);

            return to_route('admin.odoo')->with('success', 'حُفظت '.$stats['created'].' سلعة كمسودة. افتح المنتج لتفعيله بعد المراجعة.');
        } catch (DecryptException) {
            return to_route('admin.odoo')->withErrors('أعد المعاينة لاختيار الأصناف.');
        } catch (OdooException $e) {
            return to_route('admin.odoo')->withErrors($e->getMessage());
        }
    }
}
