@props(['proposal'])
@php($status = $proposal->isExpired() ? 'expired' : $proposal->status)
<span class="badge badge-{{ $proposal->archived_at ? 'draft' : $status }}">{{ $proposal->status_label }}</span>
