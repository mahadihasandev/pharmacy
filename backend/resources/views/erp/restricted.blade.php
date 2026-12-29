<x-layouts.erp
    :pageTitle="$pageTitle"
    :companyName="$companyName"
    :currency="$currency"
    :currentUser="$currentUser"
    :navGroups="$navGroups"
    :quickActions="$quickActions"
    :currentPath="$currentPath"
>
    <x-ui.error-state
        title="Access Restricted"
        description="Your employee account does not have permission to view this section. Ask an administrator to grant access."
    />
</x-layouts.erp>
