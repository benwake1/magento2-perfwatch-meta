<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Console\Command;

use Magento\Framework\App\View\Deployment\Version;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\HTTP\ClientFactory;
use PerfWatch\Meta\Model\Config;
use PerfWatch\Meta\Model\SnippetUrl;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/magento perfwatch:release [name] [--note=...]
 *
 * Marks a release in PerfWatch (POST /api/deploys), so its charts show where a
 * deploy went out and its release page compares before and after. Run it at the
 * end of a deploy, after setup:static-content:deploy.
 */
class Release extends Command
{
    /**
     * @param Config $config
     * @param EncryptorInterface $encryptor
     * @param Version $staticVersion
     * @param ClientFactory $clientFactory a new client per run, so the token reaches no other code
     * @param SnippetUrl $snippetUrl
     */
    public function __construct(
        private readonly Config $config,
        private readonly EncryptorInterface $encryptor,
        private readonly Version $staticVersion,
        private readonly ClientFactory $clientFactory,
        private readonly SnippetUrl $snippetUrl
    ) {
        parent::__construct();
    }

    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        $this->setName('perfwatch:release')
            ->setDescription('Marks a release in PerfWatch')
            ->addArgument(
                'name',
                InputArgument::OPTIONAL,
                'The release, e.g. a version or commit. Defaults to the static content version.'
            )
            ->addOption('note', null, InputOption::VALUE_REQUIRED, 'A short note shown with the release')
            ->addOption(
                'token',
                null,
                InputOption::VALUE_REQUIRED,
                'The deploy token. Defaults to PERFWATCH_DEPLOY_TOKEN, then the one saved in the admin.'
            )
            ->addOption(
                'server',
                null,
                InputOption::VALUE_REQUIRED,
                'The PerfWatch server, an https URL such as https://perf.example.com. '
                . 'Defaults to the admin setting or the snippet.'
            );
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $token = $this->token($input);
        if ($token === '') {
            $output->writeln('<error>No deploy token: save it under Stores > Configuration > PerfWatch > Tracking '
                . '> Releases, set PERFWATCH_DEPLOY_TOKEN, or pass --token.</error>');
            return Command::FAILURE;
        }

        $option = $input->getOption('server');
        $given = is_string($option) && trim($option) !== '';
        $server = $given ? $this->snippetUrl->serverOrigin($option) : $this->config->getReleaseServer();
        if ($server === null) {
            $output->writeln($given
                ? '<error>--server must be an https URL, since the deploy token is sent with the release.</error>'
                : '<error>No https PerfWatch server: add the snippet under PerfWatch > Tracking Snippet, '
                    . 'set Releases > PerfWatch Server to an https URL, or pass --server.</error>');
            return Command::FAILURE;
        }

        $release = $this->release($input);
        if ($release === '') {
            $output->writeln('<error>No release name, and no static content version to use instead.</error>');
            return Command::FAILURE;
        }

        $body = ['release' => $release];
        $note = $input->getOption('note');
        if (is_string($note) && trim($note) !== '') {
            $body['note'] = mb_substr(trim($note), 0, 255);
        }

        $client = $this->clientFactory->create();
        $client->setTimeout(15);
        $client->addHeader('Authorization', 'Bearer ' . $token);
        $client->addHeader('Accept', 'application/json');
        try {
            $client->post($server . '/api/deploys', $body);
        } catch (\Exception $e) {
            $output->writeln(
                '<error>Couldn\'t reach ' . $server . ': ' . $this->plain($e->getMessage()) . '</error>'
            );
            return Command::FAILURE;
        }

        $status = $client->getStatus();
        if ($status === 201) {
            $output->writeln('<info>Marked release ' . $release . ' in PerfWatch (' . $server . ').</info>');
            return Command::SUCCESS;
        }
        $message = match ($status) {
            401 => 'PerfWatch doesn\'t know this deploy token. Copy it again from the site\'s Install page.',
            422 => 'PerfWatch turned the release down: ' . $this->plain($this->reason($client->getBody())),
            default => 'PerfWatch answered ' . $status . '.',
        };
        $output->writeln('<error>' . $message . '</error>');
        return Command::FAILURE;
    }

    /**
     * Why PerfWatch turned a release down: the JSON answer's message, else the start of the body.
     *
     * @param string $body
     * @return string
     */
    private function reason(string $body): string
    {
        $json = json_decode($body, true);
        $message = is_array($json) && is_string($json['message'] ?? null) ? $json['message'] : $body;
        return mb_substr(trim($message), 0, 300);
    }

    /**
     * Text from elsewhere, made safe to print.
     *
     * No control characters to drive the terminal, and no <tags> for the console
     * to take as formatting.
     *
     * @param string $text
     * @return string
     */
    private function plain(string $text): string
    {
        // C0 controls, DEL, and the C1 controls as UTF-8 (\xC2\x80 to \xC2\x9F), which include CSI.
        return OutputFormatter::escape((string)preg_replace('/(?:[\x00-\x1F\x7F]|\xC2[\x80-\x9F])+/', ' ', $text));
    }

    /**
     * The token from the option, the environment or the admin, in that order.
     *
     * @param InputInterface $input
     * @return string
     */
    private function token(InputInterface $input): string
    {
        $option = $input->getOption('token');
        if (is_string($option) && trim($option) !== '') {
            return trim($option);
        }
        // An environment variable keeps the token out of the process list and shell history, and
        // Magento has no wrapper for reading one.
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        $env = getenv('PERFWATCH_DEPLOY_TOKEN');
        if (is_string($env) && trim($env) !== '') {
            return trim($env);
        }
        $saved = $this->config->getEncryptedDeployToken();
        return $saved !== '' ? trim($this->encryptor->decrypt($saved)) : '';
    }

    /**
     * The release name given, or the static content version.
     *
     * @param InputInterface $input
     * @return string
     */
    private function release(InputInterface $input): string
    {
        $name = $input->getArgument('name');
        if (is_string($name) && trim($name) !== '') {
            return mb_substr(trim($name), 0, 100);
        }
        try {
            return mb_substr((string)$this->staticVersion->getValue(), 0, 100);
        } catch (\Throwable) {
            return '';
        }
    }
}
