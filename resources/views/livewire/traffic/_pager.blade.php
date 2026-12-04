{{-- The pager of a traffic list, for the Alpine scope of trafficTable() (page is 0-based, per, total). --}}
<x-client-pagination total="total" summary="`${page * per + 1}–${Math.min((page + 1) * per, total)} of ${total.toLocaleString()}`"
    page-size-model="per" storage-key="coolify.page-size.traffic" previous-action="page = Math.max(0, page - 1)"
    next-action="page = Math.min(Math.ceil(total / per) - 1, page + 1)" previous-disabled="page === 0" next-disabled="(page + 1) * per >= total" />
