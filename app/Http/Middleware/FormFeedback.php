<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class FormFeedback
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->expectsJson()) {
            // Background polling must not consume feedback before the redirect renders it.
            $request->session()->keep(['errors', '_old_input', 'error', 'success', 'feedback_form', 'feedback_section']);
        }
        if (! $request->isMethod('GET') && $request->routeIs('admin.*')) {
            $name = $request->route()->getName();
            $parameter = $request->route('counter') ?? $request->route('material') ?? $request->route('ticket');
            $id = $parameter instanceof Model ? $parameter->getKey() : $parameter;
            $section = match (true) {
                str_starts_with($name, 'admin.display-materials.') => 'tv-materials',
                str_starts_with($name, 'admin.counters.') => 'counter-management',
                in_array($name, ['admin.ticket', 'admin.token'], true) => 'qr-tickets',
                str_starts_with($name, 'admin.ticket.') => 'ticket-history',
                default => 'tv-control',
            };
            if ($name === 'admin.display.recall' && $request->input('_section') === 'counter-management') $section = 'counter-management';
            $form = $name.($id !== null ? ':'.$id : '');
            $request->merge(['_feedback_form' => $form, '_feedback_section' => $section]);
            $request->session()->flash('feedback_form', $form);
            $request->session()->flash('feedback_section', $section);
        }

        return $next($request);
    }
}
