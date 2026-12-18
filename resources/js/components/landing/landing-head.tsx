import { Head } from '@inertiajs/react';
import type { LandingMeta } from '@/types/landing';

type LandingHeadProps = { readonly meta: LandingMeta };

const OG_IMAGE_PATH = '/images/og-landing.png';

/** Title, description, canonical URL, Open Graph and Twitter card tags for the landing page. */
export default function LandingHead({ meta }: LandingHeadProps) {
    const imageUrl = new URL(OG_IMAGE_PATH, meta.url).href;

    return (
        <Head title={meta.title}>
            <meta
                head-key="description"
                name="description"
                content={meta.description}
            />
            <link head-key="canonical" rel="canonical" href={meta.url} />
            <meta head-key="og:type" property="og:type" content="website" />
            <meta
                head-key="og:site_name"
                property="og:site_name"
                content="Chronos"
            />
            <meta
                head-key="og:title"
                property="og:title"
                content={meta.title}
            />
            <meta
                head-key="og:description"
                property="og:description"
                content={meta.description}
            />
            <meta head-key="og:url" property="og:url" content={meta.url} />
            <meta head-key="og:image" property="og:image" content={imageUrl} />
            <meta
                head-key="og:image:width"
                property="og:image:width"
                content="1200"
            />
            <meta
                head-key="og:image:height"
                property="og:image:height"
                content="630"
            />
            <meta
                head-key="twitter:card"
                name="twitter:card"
                content="summary_large_image"
            />
            <meta
                head-key="twitter:title"
                name="twitter:title"
                content={meta.title}
            />
            <meta
                head-key="twitter:description"
                name="twitter:description"
                content={meta.description}
            />
            <meta
                head-key="twitter:image"
                name="twitter:image"
                content={imageUrl}
            />
        </Head>
    );
}
