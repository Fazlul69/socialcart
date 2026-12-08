<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Picqer\Barcode\Renderers\SvgRenderer;
use Picqer\Barcode\Types\TypeCode128;

/**
 * FR-3.3: batch-printable 3x2 / 4x6 inch thermal stickers and A4 packing slips.
 * Plain HTML + print CSS, so it works from any phone or desktop browser.
 */
class LabelController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'integer',
            'size' => 'nullable|in:3x2,4x6,a4',
        ]);

        $orders = Order::with('items')->whereIn('id', $data['ids'])->orderBy('id')->get();
        $renderer = new SvgRenderer;
        $renderer->setSvgType(SvgRenderer::TYPE_SVG_INLINE);

        $barcodes = $orders->mapWithKeys(function (Order $o) use ($renderer) {
            $code = $o->tracking_code ?: $o->consignment_id ?: $o->number;
            $barcode = (new TypeCode128)->getBarcode((string) $code);

            return [$o->id => ['code' => $code, 'svg' => $renderer->render($barcode, $barcode->getWidth() * 2, 50)]];
        });

        return view('labels', [
            'orders' => $orders,
            'barcodes' => $barcodes,
            'size' => $data['size'] ?? '4x6',
            'tenant' => $request->user()->tenant,
        ]);
    }
}
