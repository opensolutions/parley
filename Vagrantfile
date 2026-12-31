# -*- mode: ruby -*-
# vi: set ft=ruby :

# PHP with the SNMP extension, and a local SNMP agent to query.
#
#     vagrant up
#     vagrant ssh -c 'cd /vagrant && php examples/...'
#
# See tools/vagrant/bootstrap.sh for the agent's credentials.

# While waiting for a VM to boot, Vagrant retries when the SSH connection is refused or reset but gives up,
# and destroys the VM, on a broken pipe. We get those from Ubuntu 26.04 as SSH starts, so retry them also.
require Vagrant.source_root.join("plugins/communicators/ssh/communicator")

VagrantPlugins::CommunicatorSSH::Communicator.prepend(Module.new do
  def connect(**opts)
    super
  rescue Errno::EPIPE
    raise Vagrant::Errors::SSHConnectionReset
  end
end)

Vagrant.configure(2) do |config|
  config.vm.box = "bento/ubuntu-26.04"
  config.vm.hostname = "snmp"

  config.vm.provider "parallels" do |prl|
    prl.name = "opensolutions-parley"
    prl.memory = 1024
    prl.cpus = 1
  end

  config.vm.provision :shell, path: "tools/vagrant/bootstrap.sh"
end
