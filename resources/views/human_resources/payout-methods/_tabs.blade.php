<ul class="nav nav-tabs mb-3">
    <li class="nav-item">
        <a @class(['nav-link', 'active' => request()->routeIs('human_resources.standing-deductions.*')])
           @if(request()->routeIs('human_resources.standing-deductions.*')) aria-current="page" @endif
           href="{{ route('human_resources.standing-deductions.index') }}">Caja de ahorro</a>
    </li>
    <li class="nav-item">
        <a @class(['nav-link', 'active' => request()->routeIs('human_resources.worker-loans.*')])
           @if(request()->routeIs('human_resources.worker-loans.*')) aria-current="page" @endif
           href="{{ route('human_resources.worker-loans.index') }}">Préstamos</a>
    </li>
    <li class="nav-item">
        <a @class(['nav-link', 'active' => request()->routeIs('human_resources.payout-methods.*')])
           @if(request()->routeIs('human_resources.payout-methods.*')) aria-current="page" @endif
           href="{{ route('human_resources.payout-methods.index') }}">
            Beneficiarios y forma de pago
        </a>
    </li>
</ul>