import AppLogo from '@/components/app-logo';
import type { AuthLayoutProps } from '@/types';

export default function AuthSplitLayout({
    children,
    title,
    description,
}: Readonly<AuthLayoutProps>) {
    return (
        <div className="relative isolate flex min-h-screen items-center justify-center overflow-hidden bg-gradient-to-b from-indigo-50 via-indigo-100 to-indigo-200 p-6 dark:from-slate-950 dark:via-indigo-950 dark:to-slate-950">
            <div
                aria-hidden
                className="absolute inset-[-10%] -z-10 [mask-image:linear-gradient(to_bottom,black,transparent_55%)] opacity-30"
                style={{
                    backgroundImage:
                        'repeating-linear-gradient(to right, rgba(164,152,228,0.6), rgba(164,152,228,0.6) 2px, transparent 2px, transparent 128px), repeating-linear-gradient(to bottom, rgba(164,152,228,0.6), rgba(164,152,228,0.6) 2px, transparent 2px, transparent 128px)',
                }}
            />

            <div className="relative flex w-full max-w-5xl overflow-hidden rounded-3xl shadow-2xl">
                <div className="relative isolate hidden w-[400px] shrink-0 flex-col justify-between overflow-hidden bg-indigo-950 px-10 py-11 text-white lg:flex">
                    <div
                        aria-hidden
                        className="absolute -top-[150px] left-[170px] -z-10 size-[380px] rounded-full bg-indigo-700 opacity-55 blur-[40px]"
                    />
                    <div
                        aria-hidden
                        className="absolute top-[430px] -left-[110px] -z-10 size-[240px] rounded-full bg-indigo-600 opacity-40 blur-[28px]"
                    />
                    <div
                        aria-hidden
                        className="absolute top-[360px] left-[300px] -z-10 size-[120px] rounded-full bg-indigo-500 opacity-25 blur-[20px]"
                    />

                    <AppLogo variant="white" />

                    <div className="flex flex-col gap-4">
                        <h1 className="text-3xl leading-tight font-semibold tracking-tight">
                            Every hour,
                            <br />
                            accounted for.
                        </h1>
                        <p className="text-base text-white/70">
                            Chronos turns tracked time into clarity — for you
                            and your whole team.
                        </p>
                    </div>

                    <div className="flex flex-col gap-3.5">
                        <div className="h-px w-full bg-white/15" />
                        <p className="text-sm font-medium text-white/70">
                            Built for teams like DevSquad
                        </p>
                    </div>
                </div>

                <div className="flex w-full flex-col justify-center gap-5 bg-white px-8 pt-10 pb-8 sm:px-14 sm:py-20 dark:bg-slate-950">
                    <div className="mb-4 flex lg:hidden">
                        <AppLogo variant="colored" className="dark:hidden" />
                        <AppLogo variant="white" className="hidden dark:flex" />
                    </div>

                    <div className="flex flex-col gap-1.5">
                        <h2 className="text-2xl font-semibold tracking-tight text-foreground">
                            {title}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {description}
                        </p>
                    </div>

                    {children}
                </div>
            </div>
        </div>
    );
}
