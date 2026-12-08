@php
    $fmt = fn ($n) => number_format($n, 0, ',', ' ').' FCFA';
    $d = fn ($s) => \Carbon\Carbon::parse($s)->format('d/m/Y');
    $t = $report['totals'];
@endphp
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><title>Rapport financier</title>@include('pdf._style')
<style>
    h2 { font-size: 13px; color: #1e4d7b; margin: 18px 0 6px; }
    .kpi td { width: 25%; padding: 4px; }
    .kpi .box strong { font-size: 13px; display: block; margin-top: 2px; }
    .neg { color: #b91c1c; }
    .lines td, .lines th { font-size: 10px; }
</style></head>
<body>
<div class="header">
    <table><tr>
        <td><span class="brand">LocaGest</span><br><span class="muted">{{ $owner }}</span></td>
        <td class="right"><h1>Rapport financier</h1>{{ $scope }}<br>Du {{ $d($report['from']) }} au {{ $d($report['to']) }}</td>
    </tr></table>
</div>

<table class="kpi"><tr>
    <td><div class="box">Encaissements<strong>{{ $fmt($t['collected']) }}</strong></div></td>
    <td><div class="box">Dépenses<strong>{{ $fmt($t['expenses']) }}</strong><span class="muted">dont refacturées : {{ $fmt($t['rebilled_expenses']) }}</span></div></td>
    <td><div class="box">Résultat net<strong class="{{ $t['net'] < 0 ? 'neg' : '' }}">{{ $fmt($t['net']) }}</strong></div></td>
    <td><div class="box">Cautions détenues<strong>{{ $fmt($report['deposits']['total']) }}</strong><span class="muted">hors caisse (RG19)</span></div></td>
</tr></table>

<h2>Résultat par mois</h2>
<table class="lines">
    <tr><th>Mois</th><th class="right">Encaissements</th><th class="right">Dépenses</th><th class="right">dont refacturées</th><th class="right">Résultat net</th></tr>
    @foreach($report['months'] as $m)
        <tr><td>{{ $m['label'] }}</td><td class="right">{{ $fmt($m['collected']) }}</td><td class="right">{{ $fmt($m['expenses']) }}</td><td class="right">{{ $fmt($m['rebilled_expenses']) }}</td><td class="right {{ $m['net'] < 0 ? 'neg' : '' }}">{{ $fmt($m['net']) }}</td></tr>
    @endforeach
    <tr class="total"><td>Total</td><td class="right">{{ $fmt($t['collected']) }}</td><td class="right">{{ $fmt($t['expenses']) }}</td><td class="right">{{ $fmt($t['rebilled_expenses']) }}</td><td class="right">{{ $fmt($t['net']) }}</td></tr>
</table>

<h2>Rentabilité par bien et par logement</h2>
<p class="muted">Les dépenses communes d'un bien sont réparties entre ses logements au prorata du loyer (RG14). Les dépenses refacturées sont exclues (RG23).</p>
<table class="lines">
    <tr><th>Logement</th><th class="right">Loyer</th><th class="right">Encaissé</th><th class="right">Dépenses directes</th><th class="right">Part commune</th><th class="right">Résultat</th></tr>
    @foreach($report['properties'] as $p)
        <tr><td colspan="6" style="background:#f3f4f6"><strong>{{ $p['name'] }}</strong> — encaissé {{ $fmt($p['collected']) }}, dépenses {{ $fmt($p['expenses']) }}, résultat <strong>{{ $fmt($p['net']) }}</strong></td></tr>
        @foreach($p['units'] as $u)
            <tr><td>{{ $u['label'] }}</td><td class="right">{{ $fmt($u['rent']) }}</td><td class="right">{{ $fmt($u['collected']) }}</td><td class="right">{{ $fmt($u['direct_expenses']) }}</td><td class="right">{{ $fmt($u['common_share']) }}</td><td class="right {{ $u['net'] < 0 ? 'neg' : '' }}">{{ $fmt($u['net']) }}</td></tr>
        @endforeach
    @endforeach
</table>

@if(count($report['categories']))
<h2>Dépenses par catégorie</h2>
<table class="lines">
    <tr><th>Catégorie</th><th class="right">Montant</th><th class="right">dont refacturé</th></tr>
    @foreach($report['categories'] as $c)
        <tr><td>{{ $c['category'] }}</td><td class="right">{{ $fmt($c['amount']) }}</td><td class="right">{{ $fmt($c['rebilled']) }}</td></tr>
    @endforeach
</table>
@endif

@if(count($report['budgets']))
<h2>Budgets : prévu / réalisé</h2>
<table class="lines">
    <tr><th>Bien</th><th>Catégorie</th><th>Période</th><th class="right">Prévu</th><th class="right">Réalisé</th><th class="right">%</th></tr>
    @foreach($report['budgets'] as $b)
        <tr><td>{{ $b['property']['name'] }}</td><td>{{ $b['category']['name'] }}</td><td>{{ $b['period_label'] }}</td><td class="right">{{ $fmt($b['amount']) }}</td><td class="right">{{ $fmt($b['spent']) }}</td><td class="right {{ $b['percent'] >= 100 ? 'neg' : '' }}">{{ $b['percent'] }} %</td></tr>
    @endforeach
</table>
@endif

@if(count($report['deposits']['items']))
<h2>Cautions détenues (F114)</h2>
<table class="lines">
    <tr><th>Locataire</th><th>Logement</th><th>Depuis le</th><th class="right">Montant</th></tr>
    @foreach($report['deposits']['items'] as $dep)
        <tr><td>{{ $dep['tenant'] }}</td><td>{{ $dep['property'] }} — {{ $dep['unit'] }}</td><td>{{ $d($dep['since']) }}</td><td class="right">{{ $fmt($dep['amount']) }}</td></tr>
    @endforeach
    <tr class="total"><td colspan="3">Total à restituer un jour</td><td class="right">{{ $fmt($report['deposits']['total']) }}</td></tr>
</table>
@endif

<div class="footer">Rapport généré par LocaGest le {{ now()->format('d/m/Y à H:i') }}. Montants en francs CFA (XOF).</div>
</body></html>
