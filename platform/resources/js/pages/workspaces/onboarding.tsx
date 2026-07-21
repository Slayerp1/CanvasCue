import { Head } from '@inertiajs/react';

export default function Onboarding() {
    return (
        <div className="flex min-h-screen items-center justify-center bg-gray-50">
            <Head title="Welcome" />
            <div className="w-full max-w-md rounded-lg border border-gray-200 bg-white p-8 shadow-sm">
                <h1 className="mb-4 text-2xl font-semibold">Welcome to CanvasCue</h1>
                <p className="mb-6 text-sm text-gray-600">
                    You don't currently belong to any active workspaces. Please wait for an invitation from your team, or create a new workspace to
                    get started.
                </p>
                {/* Future implementation for creating a workspace could go here */}
                <div className="flex flex-col space-y-3">
                    <button disabled className="w-full cursor-not-allowed rounded bg-gray-100 px-4 py-2 text-sm font-medium text-gray-500">
                        Create Workspace (Coming soon)
                    </button>
                </div>
            </div>
        </div>
    );
}
