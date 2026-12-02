<?php

namespace App\Enums;

enum AdminRole: string
{
    case SUPER_ADMIN = 'super_admin';
    case FINANCE = 'finance';
    case SUPPORT = 'support';

    public function label(): string
    {
        return match ($this) {
            self::SUPER_ADMIN => 'Super Admin',
            self::FINANCE => 'Finance',
            self::SUPPORT => 'Support',
        };
    }

    /**
     * Central permission matrix enforced on both API routes/policies and UI hints.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::SUPER_ADMIN => [
                'dashboard.view',
                'organizations.view',
                'organizations.create',
                'organizations.update',
                'organizations.toggle_status',
                'organizations.delete',
                'organizations.bulk',
                'organizations.export',
                'agents.view',
                'agents.manage',
                'packages.view',
                'packages.manage',
                'payments.view',
                'payments.checkout',
                'payments.manage_keys',
                'finance.view',
                'finance.export',
                'finance.send_report',
                'campaigns.view',
                'campaigns.create',
                'campaigns.control',
                'campaigns.export',
                'audit_logs.view',
            ],
            self::FINANCE => [
                'dashboard.view',
                'organizations.view',
                'organizations.export',
                'agents.view',
                'packages.view',
                'packages.manage',
                'payments.view',
                'payments.checkout',
                'finance.view',
                'finance.export',
                'finance.send_report',
                'campaigns.view',
                'campaigns.export',
            ],
            self::SUPPORT => [
                'dashboard.view',
                'organizations.view',
                'organizations.create',
                'organizations.update',
                'organizations.toggle_status',
                'organizations.export',
                'agents.view',
                'agents.manage',
                'packages.view',
                'payments.view',
                'campaigns.view',
                'campaigns.create',
                'campaigns.control',
                'campaigns.export',
            ],
        };
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }
}

