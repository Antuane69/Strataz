import { Button } from 'antd';
import type { ReactNode } from 'react';

export function AuthField({
    id,
    label,
    error,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="space-y-2">
            <label
                htmlFor={id}
                className="block text-sm font-semibold text-white/75"
            >
                {label}
            </label>
            {children}
            {error && (
                <p
                    id={id + '-error'}
                    role="alert"
                    className="text-sm text-red-400"
                >
                    {error}
                </p>
            )}
        </div>
    );
}

export function AuthStatus({ children }: { children: ReactNode }) {
    return (
        <p
            role="status"
            className="rounded-xl border border-green-500/20 bg-green-500/10 p-3 text-sm leading-6 text-green-300"
        >
            {children}
        </p>
    );
}

export function AuthSubmit({
    children,
    processing,
    testId,
}: {
    children: ReactNode;
    processing: boolean;
    testId: string;
}) {
    return (
        <Button
            type="primary"
            htmlType="submit"
            size="large"
            block
            loading={processing}
            disabled={processing}
            data-test={testId}
            className="mt-2 !border-green-500 !bg-green-500 !font-semibold !text-white hover:!bg-green-400"
        >
            {children}
        </Button>
    );
}

export const passwordHint =
    'Mínimo 12 caracteres, con mayúsculas, minúsculas, números y símbolos.';
