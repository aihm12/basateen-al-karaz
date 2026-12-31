<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Throwable;

final class OdooQuotation
{
    public function __construct(private OdooClient $client, private OdooSync $sync) {}

    public function review(Order $order): array
    {
        $sent = DB::table('odoo_quotations')->where('order_id', $order->id)->first();
        $denied = $sent && $sent->status === 'denied' && $sent->remote_id === null
            && $sent->source === $this->client->source() && $sent->reference === $order->order_number;
        if ($denied) {
            $sent = null;
        }
        $order->loadMissing('items.options');
        $links = $this->sync->links()->where('branch_id', $order->branch_id)->whereIn('variant_id', $order->items->pluck('variant_id'))->get()->keyBy('variant_id');
        $scope = $links->first();
        $errors = [];
        $lines = [];
        if (! $this->client->configured()) {
            $errors[] = 'اتصال Odoo غير مهيّأ.';
        }
        if (! config('odoo.send_quotes')) {
            $errors[] = 'الإرسال الفعلي معطّل. هذه معاينة محلية فقط.';
        }
        if (config('odoo.partner_id') < 1) {
            $errors[] = 'حدّد حساب عميل المتجر في Odoo قبل التفعيل.';
        }
        if (! in_array($order->status, ['confirmed', 'preparing', 'ready', 'assigned', 'out_for_delivery', 'delivered'], true)
            || $order->currency !== 'SAR' || ! ($order->payment_status === 'paid' || ($order->payment_status === 'pending' && $order->payment_method === 'cash'))) {
            $errors[] = 'يجب تأكيد الطلب والتحقق من حالة الدفع أولًا.';
        }
        $remaining = Money::cents($order->subtotal);
        $discount = Money::cents($order->discount);
        $fee = Money::cents($order->delivery_fee);
        $sum = 0;
        $tax = 0;
        foreach ($order->items->sortBy('id') as $item) {
            $link = $links->get($item->variant_id);
            $amount = Money::cents($item->total_price);
            $quantity = (int) $item->quantity;
            if (! $link || $link->issue || $link->company_id !== $scope->company_id || $link->warehouse_id !== $scope->warehouse_id) {
                $errors[] = 'صنف يحتاج ربطًا أو مراجعة قبل الإرسال — '.$item->product_name;
            }
            if ($quantity < 1 || $amount < 0 || $amount > $remaining || Money::cents($item->unit_price) * $quantity !== $amount || (float) $item->tax_rate !== 15.0) {
                $errors[] = 'راجع السعر والضريبة والكمية في الطلب.';

                continue;
            }
            $share = $remaining > 0 ? (int) round($discount * $amount / $remaining) : 0;
            $remaining -= $amount;
            $discount -= $share;
            $net = $amount - $share;
            $sum += $net;
            $tax += Money::cents($item->tax);
            $name = $item->product_name.' · '.$item->variant_name;
            if ($item->bouquet) {
                $name .= ' · '.$item->bouquet['summary'];
            }
            foreach ($item->options as $option) {
                $name .= ' · '.$option->option_name.' '.$option->value_name;
            }
            // Split the remainder to preserve exact halalas after a cart-level discount.
            $base = intdiv($net, $quantity);
            $extra = $net % $quantity;
            foreach ([[$quantity - $extra, $base], [$extra, $base + 1]] as [$count,$price]) {
                if (! $count) {
                    continue;
                }
                $lines[] = [0, 0, ['product_id' => $link?->remote_id, 'product_uom_id' => $link?->unit_id, 'name' => $name,
                    'product_uom_qty' => $count, 'price_unit' => $price / 100, 'discount' => 0,
                    'tax_ids' => [[6, 0, $link ? [$link->tax_id] : []]]]];
            }
        }
        if ($fee > 0) {
            if (config('odoo.delivery_product_id') < 1) {
                $errors[] = 'يلزم تحديد منتج خدمة التوصيل في Odoo.';
            }
            $lines[] = [0, 0, ['name' => 'التوصيل', 'product_id' => config('odoo.delivery_product_id'), 'product_uom_qty' => 1, 'price_unit' => $fee / 100, 'discount' => 0, 'tax_ids' => [[6, 0, []]]]];
        }
        if (! $scope || $remaining || $discount || $sum < 0 || $fee < 0 || $sum + $fee !== Money::cents($order->total) || $tax !== Money::cents($order->tax)) {
            $errors[] = 'تعذّر التحقق من المطابقة الكاملة للطلب.';
        }
        $values = ['partner_id' => config('odoo.partner_id'), 'warehouse_id' => $scope?->warehouse_id, 'company_id' => $scope?->company_id,
            'client_order_ref' => $order->order_number, 'order_line' => $lines];
        $token = hash_hmac('sha256', json_encode([$this->client->source(), config('odoo.partner_name'), $denied, $values, $order->status, $order->payment_status, $order->tax, $order->total], JSON_THROW_ON_ERROR), config('app.key'));

        return compact('sent', 'denied', 'values', 'errors', 'token');
    }

    public function approve(Order $order, Staff $staff, string $token): int
    {
        if (! $staff->is_active || $staff->role !== 'manager') {
            throw new OdooException('موافقة المدير مطلوبة.');
        }
        if (config('odoo.send_quotes') && config('odoo.quote_user_id')) {
            $this->client->verifyQuoteUser();
        }
        $claim = DB::transaction(function () use ($order, $staff, $token) {
            $current = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $review = $this->review($current);
            if ($review['sent'] || $review['errors'] || ! hash_equals($review['token'], $token)) {
                throw new OdooException('الطلب غير جاهز للإرسال أو سبق إرساله. حدّث المعاينة.');
            }
            if ($review['denied']) {
                $denied = DB::table('odoo_quotations')->where('order_id', $current->id)->where('status', 'denied')->whereNull('remote_id');
                $id = $denied->lockForUpdate()->sole()->id;
                $denied->update(['staff_id' => $staff->id, 'status' => 'checking', 'updated_at' => now()]);
            } else {
                $id = DB::table('odoo_quotations')->insertGetId(['order_id' => $current->id, 'staff_id' => $staff->id,
                    'source' => $this->client->source(), 'reference' => $current->order_number, 'status' => 'checking', 'created_at' => now(), 'updated_at' => now()]);
            }

            return [$id, $current, $review['values']];
        });
        [$id,$current,$values] = $claim;
        $record = DB::table('odoo_quotations')->where('id', $id);
        $company = $values['company_id'];
        $ctx = ['allowed_company_ids' => [$company]];
        $domain = [['company_id', '=', $company], ['client_order_ref', '=', $current->order_number]];
        try {
            $existing = $this->client->search('sale.order', $domain, ['id'], 1, $ctx);
            if (! $existing) {
                $expected = config('odoo.partner_name');
                $partner = $this->client->search('res.partner', [['id', '=', $values['partner_id']], ['active', '=', true], ['company_id', 'in', [false, $company]]], $expected ? ['id', 'name'] : ['id'], 1, $ctx);
                if (! $partner || $partner[0]['id'] !== $values['partner_id'] || ($expected && $partner[0]['name'] !== $expected)) {
                    throw new OdooException('تعذر التحقق من حساب عميل المتجر.');
                }
                if (Money::cents($current->delivery_fee) > 0 && ! $this->client->search('product.product', [
                    ['id', '=', config('odoo.delivery_product_id')], ['active', '=', true], ['type', '=', 'service'], ['sale_ok', '=', true], ['company_id', 'in', [false, $company]],
                ], ['id'], 1, $ctx)) {
                    throw new OdooException('راجع إعداد خدمة التوصيل.');
                }
            }
        } catch (Throwable $e) {
            // A failed preflight cannot have created anything in Odoo.
            $record->where('status', 'checking')->delete();
            throw new OdooException('تعذّر فحص حساب العميل أو خدمة التوصيل أو الطلب قبل الإرسال.');
        }
        if ($existing) {
            $record->update(['status' => 'review', 'remote_id' => $existing[0]['id'], 'updated_at' => now()]);
            throw new OdooException('يوجد عرض بنفس المرجع. راجعه في Odoo.');
        }
        $record->update(['status' => 'sending', 'updated_at' => now()]);
        $remote = null;
        try {
            $remote = $this->client->createQuotation($values, $company);
            $record->update(['remote_id' => $remote, 'updated_at' => now()]);
            $result = $this->client->search('sale.order', [...$domain, ['id', '=', $remote]], ['id', 'state', 'amount_total', 'amount_tax', 'currency_id', 'partner_id', 'warehouse_id'], 1, $ctx)[0] ?? null;
            if (! $result || $result['state'] !== 'draft' || ($result['currency_id'][1] ?? null) !== 'SAR'
                || ($result['partner_id'][0] ?? null) !== $values['partner_id'] || ($result['warehouse_id'][0] ?? null) !== $values['warehouse_id']
                || Money::cents($result['amount_total']) !== Money::cents($current->total) || Money::cents($result['amount_tax']) !== Money::cents($current->tax)) {
                throw new OdooException('نتيجة غير مطابقة.');
            }
            $record->update(['status' => 'draft', 'updated_at' => now()]);

            return $remote;
        } catch (Throwable $e) {
            // A read permission failure after creation must never allow a second create.
            if ($remote === null && $e instanceof OdooException && $e->getCode() === 403) {
                $record->update(['status' => 'denied', 'updated_at' => now()]);
                throw new OdooException('رفض Odoo إنشاء المسودة. راجع صلاحيات المبيعات لمستخدم الربط.', 403);
            }
            // A lost response may hide a successful write. Keep the unique claim and never blindly retry.
            $record->update(['status' => 'review', 'updated_at' => now()]);
            throw new OdooException('لم نتأكد من مطابقة النتيجة. راجع مرجع الطلب في Odoo. تم منع تكرار الإرسال.');
        }
    }
}
