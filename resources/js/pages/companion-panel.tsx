import Companion from './companion';

/** The companion in the little window over any page. */
export default function CompanionPanel(props: React.ComponentProps<typeof Companion>) {
    return <Companion {...props} panel />;
}
