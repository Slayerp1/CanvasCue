export default function SettingsLayout({ children }: { children: React.ReactNode }) {
    return (
        <div className="w-full px-6 py-8 lg:px-16 lg:py-10">
            <section className="mx-auto w-full max-w-[1180px]">{children}</section>
        </div>
    );
}
